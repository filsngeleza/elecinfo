<?php

namespace App\Services;

use App\Filament\Resources\EmployeeResource;
use App\Filament\Resources\LeaveRequestResource;
use App\Models\Employee;
use App\Models\EmployeeCertification;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketTimeEntry;
use App\Models\Training;
use App\Models\User;
use App\Models\WorkLog;
use App\Notifications\StaffAlert;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Ressources humaines (M14).
 * - Affectation : un congé validé bloque l'affectation sur sa période ; une mission qui exige une habilitation électrique
 *   n'est confiée qu'à une personne dont l'habilitation (ou une habilitation supérieure) est valide à la date de la mission.
 * - Spécialités : les techniciens spécialistes du domaine de l'intervention sont proposés en premier.
 * - Certifications et habilitations : alerte 60 jours avant l'expiration (RH et personne concernée).
 */
class HrService
{
    /** Habilitations couvertes par chaque niveau (un chargé de travaux couvre l'exécutant, etc.). */
    public const COVERS = [
        'B1' => ['B0'], 'B1V' => ['B1', 'B0'], 'B2' => ['B1', 'B0'], 'B2V' => ['B2', 'B1V', 'B1', 'B0'], 'BR' => ['B0'], 'BC' => ['B0'], 'BE' => ['B0'], 'BP' => ['B0'],
        'H1' => ['H0'], 'H1V' => ['H1', 'H0'], 'H2' => ['H1', 'H0'], 'H2V' => ['H2', 'H1V', 'H1', 'H0'], 'HC' => ['H0'],
    ];

    public function satisfies(string $held, string $required): bool
    {
        return $held === $required || in_array($required, self::COVERS[$held] ?? [], true);
    }

    /** L'employé détient-il une habilitation valide couvrant le niveau exigé à cette date ? */
    public function hasClearance(Employee $e, string $required, \DateTimeInterface $on): bool
    {
        return $e->clearances()->get()->contains(fn (EmployeeCertification $c) => $c->isValidOn($on) && $this->satisfies($c->name, $required));
    }

    public function onLeave(Employee $e, \DateTimeInterface $from, ?\DateTimeInterface $to = null): ?LeaveRequest
    {
        $tz = config('elecinfo.timezone');
        $f = Carbon::instance($from)->timezone($tz)->toDateString();
        $t = Carbon::instance($to ?? $from)->timezone($tz)->toDateString();

        return $e->leaves()->approvedOverlapping($f, $t)->first();
    }

    /**
     * Vérifie que chaque personne peut être affectée à une mission à cette date.
     *
     * @param  list<int>  $userIds
     */
    public function assertAssignable(array $userIds, ?\DateTimeInterface $on, ?string $clearance): void
    {
        if (! $userIds || (! $on && ! $clearance)) {
            return;
        }
        $date = $on ?? now();
        $problems = [];
        $users = User::query()->whereIn('id', $userIds)->with('employee')->get();
        foreach ($users as $u) {
            $e = $u->employee;
            if ($on && $e && ($leave = $this->onLeave($e, $on))) {
                $problems[] = $u->name.' est en congé du '.$leave->starts_on->format('d/m/Y').' au '.$leave->ends_on->format('d/m/Y').'.';
            }
            if ($clearance && (! $e || ! $this->hasClearance($e, $clearance, $date))) {
                $problems[] = $u->name.' n\'a pas d\'habilitation '.$clearance.' valide au '.Carbon::instance($date)->timezone(config('elecinfo.timezone'))->format('d/m/Y').'.';
            }
        }
        if ($problems) {
            throw ValidationException::withMessages(['technicians' => implode(' ', $problems)]);
        }
    }

    /**
     * Techniciens proposés pour une intervention : spécialistes du domaine d'abord, indisponibles signalés.
     *
     * @return array<int, string>
     */
    public function technicianOptions(?Ticket $ticket, array $base): array
    {
        if (! $ticket) {
            return $base;
        }
        $employees = Employee::query()->whereIn('user_id', array_keys($base))->with(['leaves', 'clearances'])->get()->keyBy('user_id');
        $rows = [];
        foreach ($base as $id => $name) {
            $e = $employees[$id] ?? null;
            $specialist = $e && in_array($ticket->domain, (array) $e->specialties, true);
            $notes = [];
            if ($specialist) {
                $notes[] = 'spécialiste';
            }
            if ($ticket->scheduled_at && $e && $this->onLeave($e, $ticket->scheduled_at)) {
                $notes[] = 'en congé';
            }
            if ($ticket->required_clearance && (! $e || ! $this->hasClearance($e, $ticket->required_clearance, $ticket->scheduled_at ?? now()))) {
                $notes[] = 'sans habilitation '.$ticket->required_clearance;
            }
            $rows[] = [$id, $name.($notes ? ' ('.implode(', ', $notes).')' : ''), $specialist ? 0 : 1, $name];
        }
        usort($rows, fn ($a, $b) => [$a[2], $a[3]] <=> [$b[2], $b[3]]);

        return collect($rows)->mapWithKeys(fn ($r) => [$r[0] => $r[1]])->all();
    }

    /** Équipe affectée à une intervention : ses membres disposant d'un compte deviennent les techniciens. */
    public function assignTeamToTicket(Ticket $ticket, Team $team, User $by): void
    {
        $ids = $team->employees()->where('employees.active', true)->whereNotNull('user_id')->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        if (! $ids) {
            throw ValidationException::withMessages(['team' => 'Cette équipe n\'a aucun membre avec un compte d\'accès.']);
        }
        app(TicketService::class)->assign($ticket, $ids, $by); // contrôles congés et habilitations
        $ticket->update(['team_id' => $team->id]);
    }

    /** Équipe affectée à un projet : chaque membre rejoint le projet sur la période (hors membres en congé sur toute la période). */
    public function assignTeamToProject(Project $project, Team $team, string $from, string $to, User $by, int $allocation = 100): int
    {
        if ($to < $from) {
            throw ValidationException::withMessages(['to' => 'La fin doit suivre le début.']);
        }
        $added = 0;
        foreach ($team->employees()->where('employees.active', true)->whereNotNull('user_id')->get() as $e) {
            if ($project->members()->where('user_id', $e->user_id)->whereDate('from_date', '<=', $to)->whereDate('to_date', '>=', $from)->exists()) {
                continue;
            }
            ProjectMember::query()->create(['project_id' => $project->id, 'user_id' => $e->user_id, 'role' => 'Équipe '.$team->name, 'allocation' => $allocation, 'from_date' => $from, 'to_date' => $to]);
            $added++;
        }
        $project->update(['team_id' => $team->id]);
        Audit::log('project.team', $project, ['team' => $team->name, 'from' => $from, 'to' => $to, 'added' => $added], $by->id);

        return $added;
    }

    // ---- Congés ----

    public function requestLeave(Employee $e, array $data, User $by): LeaveRequest
    {
        $from = Carbon::parse($data['starts_on'] ?? null)->toDateString();
        $to = Carbon::parse($data['ends_on'] ?? null)->toDateString();
        if ($to < $from) {
            throw ValidationException::withMessages(['ends_on' => 'La date de fin doit suivre la date de début.']);
        }
        if (! array_key_exists($data['type'] ?? '', LeaveRequest::TYPES)) {
            throw ValidationException::withMessages(['type' => 'Choisissez le type d\'absence.']);
        }
        $overlap = $e->leaves()->whereIn('status', ['requested', 'approved'])->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['starts_on' => 'Une demande couvre déjà tout ou partie de cette période.']);
        }
        $leave = $e->leaves()->create(['type' => $data['type'], 'starts_on' => $from, 'ends_on' => $to, 'reason' => $data['reason'] ?? null, 'requested_by' => $by->id]);
        Audit::log('leave.requested', $leave, ['employee' => $e->number, 'from' => $from, 'to' => $to], $by->id);
        $this->alert('hr.leave_approve', 'Demande de congé : '.$e->name, LeaveRequest::TYPES[$leave->type].' du '.$leave->starts_on->format('d/m/Y').' au '.$leave->ends_on->format('d/m/Y'),
            LeaveRequestResource::getUrl('index', panel: 'admin'), $by);

        return $leave;
    }

    /**
     * Décision sur une demande : par un valideur habilité, jamais sur sa propre demande.
     * Retourne les interventions déjà planifiées sur la période, à réaffecter.
     *
     * @return Collection<int, Ticket>
     */
    public function decideLeave(LeaveRequest $leave, bool $approve, User $by, ?string $note = null): Collection
    {
        if ($leave->status !== 'requested') {
            throw ValidationException::withMessages(['status' => 'Cette demande a déjà été traitée.']);
        }
        if (! $by->can('hr.leave_approve') || (int) $leave->employee->user_id === (int) $by->id) {
            throw ValidationException::withMessages(['status' => 'Seul un valideur habilité, autre que le demandeur, peut décider de cette demande.']);
        }
        if (! $approve && blank($note)) {
            throw ValidationException::withMessages(['decision_note' => 'Indiquez le motif du refus.']);
        }
        $leave->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
        Audit::log($approve ? 'leave.approved' : 'leave.rejected', $leave, ['employee' => $leave->employee->number], $by->id);
        $conflicts = $approve ? $this->conflictingTickets($leave) : collect();
        if ($u = $leave->employee->user) {
            $this->safely(fn () => $u->notify(new StaffAlert(
                $approve ? 'Congé validé' : 'Congé refusé',
                LeaveRequest::TYPES[$leave->type].' du '.$leave->starts_on->format('d/m/Y').' au '.$leave->ends_on->format('d/m/Y').($note ? ' · '.$note : ''), null)));
        }
        if ($conflicts->isNotEmpty()) {
            $this->alert('tickets.assign', 'Interventions à réaffecter : '.$leave->employee->name.' en congé',
                $conflicts->map(fn (Ticket $t) => $t->reference.' le '.$t->scheduled_at->timezone(config('elecinfo.timezone'))->format('d/m/Y'))->implode(', '), null);
        }

        return $conflicts;
    }

    /** @return Collection<int, Ticket> */
    public function conflictingTickets(LeaveRequest $leave): Collection
    {
        if (! $leave->employee->user_id) {
            return collect();
        }
        $tz = config('elecinfo.timezone');
        $from = Carbon::parse($leave->starts_on->toDateString(), $tz)->startOfDay()->utc();
        $to = Carbon::parse($leave->ends_on->toDateString(), $tz)->endOfDay()->utc();

        return Ticket::query()->whereNotIn('status', ['resolved', 'closed', 'cancelled'])->whereBetween('scheduled_at', [$from, $to])
            ->whereHas('technicians', fn ($q) => $q->where('users.id', $leave->employee->user_id))->orderBy('scheduled_at')->get();
    }

    public function cancelLeave(LeaveRequest $leave, User $by): void
    {
        $own = (int) $leave->employee->user_id === (int) $by->id;
        if (! in_array($leave->status, ['requested', 'approved'], true) || (! $own && ! $by->can('hr.manage'))) {
            throw ValidationException::withMessages(['status' => 'Cette demande ne peut pas être annulée.']);
        }
        if ($leave->status === 'approved' && ! $by->can('hr.manage')) {
            throw ValidationException::withMessages(['status' => 'Un congé validé s\'annule par les RH.']);
        }
        $leave->update(['status' => 'cancelled']);
        Audit::log('leave.cancelled', $leave, [], $by->id);
    }

    // ---- Planning et heures ----

    /**
     * Planning consolidé : pour chaque employé actif et chaque jour, absences, interventions, formations et projets.
     *
     * @return list<array{employee: Employee, days: array<string, list<array{type: string, label: string}>>}>
     */
    public function planning(Carbon $from, Carbon $to, ?int $teamId = null): array
    {
        $tz = config('elecinfo.timezone');
        $employees = Employee::query()->where('active', true)->when($teamId, fn ($q) => $q->whereHas('teams', fn ($w) => $w->where('teams.id', $teamId)))->orderBy('name')->get();
        $days = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $days[] = $d->toDateString();
        }
        $f = $from->toDateString();
        $t = $to->toDateString();
        $ids = $employees->pluck('id');
        $userIds = $employees->pluck('user_id')->filter();
        $leaves = LeaveRequest::query()->whereIn('employee_id', $ids)->approvedOverlapping($f, $t)->get()->groupBy('employee_id');
        $trainings = Training::query()->whereIn('employee_id', $ids)->where('status', '!=', 'cancelled')->whereDate('starts_on', '<=', $t)
            ->where(fn ($q) => $q->whereDate('ends_on', '>=', $f)->orWhere(fn ($w) => $w->whereNull('ends_on')->whereDate('starts_on', '>=', $f)))->get()->groupBy('employee_id');
        $tickets = Ticket::query()->whereNotIn('status', ['cancelled'])->whereBetween('scheduled_at', [Carbon::parse($f, $tz)->startOfDay()->utc(), Carbon::parse($t, $tz)->endOfDay()->utc()])
            ->whereHas('technicians', fn ($q) => $q->whereIn('users.id', $userIds))->with(['technicians:id', 'client:id,name'])->get();
        $members = ProjectMember::query()->whereIn('user_id', $userIds)->whereDate('from_date', '<=', $t)->whereDate('to_date', '>=', $f)->with('project:id,code,title')->get()->groupBy('user_id');

        $out = [];
        foreach ($employees as $e) {
            $row = array_fill_keys($days, []);
            foreach ($days as $day) {
                foreach ($leaves[$e->id] ?? [] as $l) {
                    if ($l->starts_on->toDateString() <= $day && $l->ends_on->toDateString() >= $day) {
                        $row[$day][] = ['type' => 'leave', 'label' => LeaveRequest::TYPES[$l->type]];
                    }
                }
                foreach ($trainings[$e->id] ?? [] as $tr) {
                    if ($tr->starts_on->toDateString() <= $day && ($tr->ends_on ?? $tr->starts_on)->toDateString() >= $day) {
                        $row[$day][] = ['type' => 'training', 'label' => 'Formation : '.$tr->title];
                    }
                }
                foreach ($members[$e->user_id] ?? [] as $m) {
                    if ($m->from_date->toDateString() <= $day && $m->to_date->toDateString() >= $day) {
                        $row[$day][] = ['type' => 'project', 'label' => $m->project->code.' ('.$m->allocation.' %)'];
                    }
                }
            }
            if ($e->user_id) {
                foreach ($tickets as $tk) {
                    if ($tk->technicians->contains('id', $e->user_id)) {
                        $day = $tk->scheduled_at->timezone($tz)->toDateString();
                        if (isset($row[$day])) {
                            $row[$day][] = ['type' => 'ticket', 'label' => $tk->scheduled_at->timezone($tz)->format('H:i').' '.$tk->reference.' · '.$tk->client?->name];
                        }
                    }
                }
            }
            $out[] = ['employee' => $e, 'days' => $row];
        }

        return $out;
    }

    /**
     * Relevé des heures sur une période : pointages d'intervention et heures déclarées.
     *
     * @return list<array{employee: Employee, tickets: float, logs: float, total: float, by_activity: array<string, float>}>
     */
    public function hours(Carbon $from, Carbon $to): array
    {
        $tz = config('elecinfo.timezone');
        $start = Carbon::parse($from->toDateString(), $tz)->startOfDay()->utc();
        $end = Carbon::parse($to->toDateString(), $tz)->endOfDay()->utc();
        $out = [];
        foreach (Employee::query()->orderBy('name')->get() as $e) {
            $ticketMinutes = $e->user_id ? (int) TicketTimeEntry::query()->where('user_id', $e->user_id)->whereNotNull('minutes')->whereBetween('started_at', [$start, $end])->sum('minutes') : 0;
            $logs = WorkLog::query()->where('employee_id', $e->id)->whereDate('worked_on', '>=', $from->toDateString())->whereDate('worked_on', '<=', $to->toDateString())->get();
            $by = $logs->groupBy('activity')->map(fn ($g) => round((float) $g->sum('hours'), 2))->all();
            $tk = round($ticketMinutes / 60, 2);
            $lg = round((float) $logs->sum('hours'), 2);
            if ($tk == 0 && $lg == 0 && ! $e->active) {
                continue;
            }
            $out[] = ['employee' => $e, 'tickets' => $tk, 'logs' => $lg, 'total' => round($tk + $lg, 2), 'by_activity' => $by];
        }

        return $out;
    }

    // ---- Échéances ----

    public function tickIfDue(): void
    {
        if (Cache::add('hr.tick', now()->toIso8601String(), 3600)) {
            try {
                $this->alertExpiring();
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** Certifications et habilitations expirant dans les 60 jours (ou expirées) : une alerte par date d'expiration. */
    public function alertExpiring(): int
    {
        $today = today(config('elecinfo.timezone'));
        $limit = $today->copy()->addDays(EmployeeCertification::ALERT_DAYS);
        $n = 0;
        foreach (EmployeeCertification::query()->whereNotNull('expires_on')->whereNull('alerted_on')->whereDate('expires_on', '<=', $limit)->with('employee.user')->get() as $c) {
            if (! $c->employee->active) {
                continue;
            }
            $what = ($c->kind === 'habilitation' ? 'Habilitation ' : 'Certification ').$c->label();
            $title = ($c->expires_on->lt($today) ? 'Expirée : ' : 'Expire bientôt : ').$what;
            $body = $c->employee->name.' · expiration le '.$c->expires_on->format('d/m/Y');
            $this->alert('hr.manage', $title, $body, EmployeeResource::getUrl('view', ['record' => $c->employee], panel: 'admin'));
            if ($u = $c->employee->user) {
                $this->safely(fn () => $u->notify(new StaffAlert($title, $body, null)));
            }
            $c->update(['alerted_on' => $today]);
            $n++;
        }

        return $n;
    }

    private function alert(string $permission, string $title, string $body, ?string $url, ?User $except = null): void
    {
        foreach (User::permission($permission)->where('is_active', true)->when($except, fn ($q) => $q->where('id', '!=', $except->id))->get() as $u) {
            $this->safely(fn () => $u->notify(new StaffAlert($title, $body, $url)));
        }
    }

    private function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
