<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectAcceptance;
use App\Models\ProjectBudgetLine;
use App\Models\ProjectChangeRequest;
use App\Models\ProjectMember;
use App\Models\ProjectReserve;
use App\Models\ProjectTask;
use App\Models\Quote;
use App\Models\Sequence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Règles métier de la gestion des projets (M05) : création (depuis un devis accepté), phases types,
 * planification (dépendances, décalage des successeurs, chemin critique), ressources, budget figé et révisions,
 * modifications validées par le client, réception et clôture.
 */
class ProjectService
{
    public function create(array $data, User $by): Project
    {
        return DB::transaction(function () use ($data, $by) {
            $start = isset($data['start_date']) ? Carbon::parse($data['start_date']) : today(config('elecinfo.timezone'));
            $project = Project::query()->create($data + [
                'code' => Sequence::next('project', 'PRJ', null, 3),
                'status' => 'draft',
                'created_by' => $by->id,
                'manager_id' => $data['manager_id'] ?? $by->id,
                'start_date' => $start,
                'next_report_on' => $this->nextReportDate($data['report_frequency'] ?? 'weekly', $start),
            ]);
            foreach (Project::PHASE_TEMPLATES[$project->type] ?? [] as $i => $name) {
                $project->phases()->create(['name' => $name, 'position' => $i + 1]);
            }
            Audit::log('project.created', $project, ['code' => $project->code], $by->id);

            return $project->refresh();
        });
    }

    /** Un projet se crée depuis un devis accepté : client, site, objet et montant vendu sont repris. */
    public function createFromQuote(Quote $quote, string $type, User $by): Project
    {
        if (! in_array($quote->status, ['accepted', 'converted'], true)) {
            throw ValidationException::withMessages(['quote' => __('Seul un devis accepté par le client peut devenir un projet.')]);
        }
        if (Project::query()->where('quote_id', $quote->id)->exists()) {
            throw ValidationException::withMessages(['quote' => __('Un projet existe déjà pour ce devis.')]);
        }

        return $this->create([
            'type' => $type, 'title' => $quote->title, 'client_id' => $quote->client_id,
            'quote_id' => $quote->id, 'currency' => $quote->currency, 'contract_amount' => $quote->subtotal,
        ], $by);
    }

    /** Avertissements (non bloquants) : une tâche ne devrait pas démarrer avant la fin de ses tâches amont. */
    public function dependencyWarnings(ProjectTask $task): array
    {
        $warnings = [];
        foreach ($task->predecessors as $pred) {
            if ($pred->status !== 'done') {
                $warnings[] = __('La tâche amont « :name » n\'est pas terminée.', ['name' => $pred->name]);
            } elseif ($task->start_date->lte($pred->end_date)) {
                $warnings[] = __('La tâche démarre avant la fin de « :name ».', ['name' => $pred->name]);
            }
        }

        return $warnings;
    }

    /** Change le statut (Kanban) et renvoie les avertissements de dépendance. */
    public function setTaskStatus(ProjectTask $task, string $status, User $by): array
    {
        if (! array_key_exists($status, ProjectTask::STATUSES)) {
            throw ValidationException::withMessages(['status' => __('Statut inconnu.')]);
        }
        $warnings = in_array($status, ['in_progress', 'done'], true) ? $this->dependencyWarnings($task) : [];
        $task->update(['status' => $status]);
        Audit::log('project.task_status', $task, ['status' => $status], $by->id);

        return $warnings;
    }

    public function addDependency(ProjectTask $task, ProjectTask $dependsOn): void
    {
        if ($task->project_id !== $dependsOn->project_id || $task->id === $dependsOn->id) {
            throw ValidationException::withMessages(['depends_on' => __('Dépendance invalide.')]);
        }
        if (in_array($task->id, $this->upstreamIds($dependsOn), true)) {
            throw ValidationException::withMessages(['depends_on' => __('Cette dépendance créerait une boucle.')]);
        }
        $task->predecessors()->syncWithoutDetaching([$dependsOn->id]);
        $this->cascade($dependsOn);
        $this->refreshEndDate($task->project);
    }

    /**
     * Déplace une tâche (Gantt) en gardant sa durée : ses successeurs sont décalés pour démarrer après elle,
     * et la date de fin du projet est mise à jour.
     */
    public function moveTask(ProjectTask $task, Carbon|string $newStart, User $by): void
    {
        DB::transaction(function () use ($task, $newStart, $by) {
            $newStart = Carbon::parse($newStart)->startOfDay();
            $days = $task->durationDays();
            $task->update(['start_date' => $newStart, 'end_date' => $newStart->copy()->addDays($days - 1)]);
            $this->cascade($task);
            $this->refreshEndDate($task->project);
            Audit::log('project.task_moved', $task, ['start_date' => $newStart->toDateString()], $by->id);
        });
    }

    /** Décale récursivement les successeurs qui démarreraient avant la fin de la tâche. */
    private function cascade(ProjectTask $task, int $depth = 0): void
    {
        if ($depth > 200) {
            return;
        }
        foreach ($task->successors()->get() as $succ) {
            $earliest = $task->end_date->copy()->addDay();
            if ($succ->start_date->lt($earliest)) {
                $days = $succ->durationDays();
                $succ->update(['start_date' => $earliest, 'end_date' => $earliest->copy()->addDays($days - 1)]);
            }
            $this->cascade($succ->fresh(), $depth + 1);
        }
    }

    public function refreshEndDate(Project $project): void
    {
        $max = $project->tasks()->max('end_date');
        if ($max) {
            $project->update(['end_date' => $max]);
        }
    }

    private function upstreamIds(ProjectTask $task, array $seen = []): array
    {
        foreach ($task->predecessors as $p) {
            if (! in_array($p->id, $seen, true)) {
                $seen[] = $p->id;
                $seen = $this->upstreamIds($p, $seen);
            }
        }

        return $seen;
    }

    /** Chemin critique : plus longue chaîne de tâches dépendantes (en jours calendaires). */
    public function criticalPath(Project $project): array
    {
        $tasks = $project->tasks()->with('predecessors:id')->get()->keyBy('id');
        $finish = [];
        $prev = [];
        $visit = function (int $id) use (&$visit, &$finish, &$prev, $tasks) {
            if (isset($finish[$id])) {
                return $finish[$id];
            }
            $finish[$id] = 0; // garde contre une boucle
            $best = 0;
            $bestPred = null;
            foreach ($tasks[$id]->predecessors as $p) {
                if (isset($tasks[$p->id]) && ($f = $visit($p->id)) > $best) {
                    $best = $f;
                    $bestPred = $p->id;
                }
            }
            $prev[$id] = $bestPred;

            return $finish[$id] = $best + $tasks[$id]->durationDays();
        };
        foreach ($tasks->keys() as $id) {
            $visit($id);
        }
        if (! $finish) {
            return [];
        }
        $id = array_search(max($finish), $finish, true);
        $path = [];
        while ($id !== null) {
            array_unshift($path, $id);
            $id = $prev[$id] ?? null;
        }

        return $path;
    }

    /**
     * Surcharges : périodes où une personne est affectée à plus de 100 % (tous projets confondus).
     *
     * @return Collection<int, array{user: User, date: string, allocation: int}>
     */
    public function overloads(?Project $project = null): Collection
    {
        $userIds = $project ? $project->members()->pluck('user_id')->unique() : ProjectMember::query()->distinct()->pluck('user_id');
        $out = collect();
        foreach ($userIds as $uid) {
            $rows = ProjectMember::query()->with('user')->where('user_id', $uid)
                ->whereHas('project', fn ($q) => $q->whereNotIn('status', ['closed']))->get();
            foreach ($rows->pluck('from_date')->unique() as $date) {
                $total = $rows->filter(fn ($r) => $r->from_date->lte($date) && $r->to_date->gte($date))->sum('allocation');
                if ($total > 100) {
                    $out->push(['user' => $rows->first()->user, 'date' => $date->toDateString(), 'allocation' => (int) $total]);
                    break;
                }
            }
        }

        return $out;
    }

    /** Validation du budget : le budget initial et la date de fin de référence sont figés. */
    public function freezeBudget(Project $project, User $by): void
    {
        if ($project->isBudgetFrozen()) {
            throw ValidationException::withMessages(['budget' => __('Le budget est déjà validé.')]);
        }
        if (! $project->budgetLines()->exists()) {
            throw ValidationException::withMessages(['budget' => __('Ajoutez au moins une ligne de budget avant de le valider.')]);
        }
        DB::transaction(function () use ($project, $by) {
            foreach ($project->budgetLines as $line) {
                $line->forceFill(['initial_amount' => $line->amount])->saveQuietly();
            }
            $project->update([
                'budget_frozen_at' => now(), 'baseline_end_date' => $project->end_date,
                'status' => $project->status === 'draft' ? 'active' : $project->status,
            ]);
            Audit::log('project.budget_frozen', $project, ['total' => (float) $project->budgetLines()->sum('amount')], $by->id);
        });
    }

    /** Révision tracée d'une ligne de budget validé. */
    public function reviseBudgetLine(ProjectBudgetLine $line, float $newAmount, string $reason, User $by, ?ProjectChangeRequest $cr = null): void
    {
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => __('Le motif de la révision est obligatoire.')]);
        }
        DB::transaction(function () use ($line, $newAmount, $reason, $by, $cr) {
            $old = (float) $line->amount;
            $line->revisionInProgress = true;
            $line->amount = $newAmount;
            $line->save();
            $line->revisions()->create([
                'old_amount' => $old, 'new_amount' => $newAmount, 'reason' => $reason,
                'project_change_request_id' => $cr?->id, 'user_id' => $by->id,
            ]);
            Audit::log('project.budget_revised', $line, ['old' => $old, 'new' => $newAmount, 'reason' => $reason], $by->id);
        });
    }

    /**
     * Écart budget / réel par lot.
     *
     * @return Collection<int, array{phase: string, initial: float, budget: float, spent: float, variance: float}>
     */
    public function varianceByPhase(Project $project): Collection
    {
        $lines = $project->budgetLines()->get()->groupBy(fn ($l) => $l->project_phase_id ?? 0);
        $spent = $project->expenses()->get()->groupBy(fn ($e) => $e->project_phase_id ?? 0);
        $names = $project->phases()->pluck('name', 'id');
        $ids = collect($lines->keys())->merge($spent->keys())->unique()->sort();

        return $ids->map(function ($id) use ($lines, $spent, $names) {
            $budget = (float) ($lines[$id] ?? collect())->sum('amount');
            $s = (float) ($spent[$id] ?? collect())->sum('amount');

            return [
                'phase' => $id ? ($names[$id] ?? '—') : __('Hors lot'),
                'initial' => (float) ($lines[$id] ?? collect())->sum('initial_amount'),
                'budget' => $budget, 'spent' => $s, 'variance' => round($budget - $s, 2),
            ];
        })->values();
    }

    /** Avancement physique (tâches pondérées par la charge, sinon par la durée) et financier (dépenses / budget). */
    public function progress(Project $project): array
    {
        $tasks = $project->tasks()->get();
        $weight = fn ($t) => (float) $t->planned_hours > 0 ? (float) $t->planned_hours : $t->durationDays();
        $total = $tasks->sum($weight);
        $physical = $total > 0 ? round($tasks->sum(fn ($t) => $weight($t) * $t->progress) / $total, 1) : 0.0;
        $budget = (float) $project->budgetLines()->sum('amount');
        $spent = (float) $project->expenses()->sum('amount');
        $financial = $budget > 0 ? round($spent / $budget * 100, 1) : 0.0;

        return ['physical' => $physical, 'financial' => $financial, 'gap' => round($financial - $physical, 1), 'budget' => $budget, 'spent' => $spent];
    }

    /**
     * Modification validée par le client : budget (révision tracée), montant vendu et planning mis à jour.
     */
    public function approveChange(ProjectChangeRequest $cr, string $clientApprovalName, User $by): void
    {
        if ($cr->status !== 'proposed') {
            throw ValidationException::withMessages(['status' => __('Cette demande a déjà été traitée.')]);
        }
        if (blank($clientApprovalName)) {
            throw ValidationException::withMessages(['client_approval_name' => __('Indiquez qui a validé la modification côté client.')]);
        }
        DB::transaction(function () use ($cr, $clientApprovalName, $by) {
            $project = $cr->project()->lockForUpdate()->first();
            if ((float) $cr->cost_impact != 0.0) {
                $line = $project->budgetLines()->where('project_phase_id', $cr->project_phase_id)->where('nature', $cr->nature)->first();
                if (! $line) {
                    $line = new ProjectBudgetLine(['project_id' => $project->id, 'project_phase_id' => $cr->project_phase_id, 'nature' => $cr->nature, 'label' => $cr->reference, 'amount' => 0, 'initial_amount' => 0]);
                    $line->revisionInProgress = true;
                    $line->save();
                }
                if ($project->isBudgetFrozen()) {
                    $this->reviseBudgetLine($line, (float) $line->amount + (float) $cr->cost_impact, __('Modification :ref : :title', ['ref' => $cr->reference, 'title' => $cr->title]), $by, $cr);
                } else {
                    $line->update(['amount' => (float) $line->amount + (float) $cr->cost_impact]);
                }
            }
            $changes = ['contract_amount' => (float) $project->contract_amount + (float) $cr->price_impact];
            if ($cr->delay_days && $project->end_date) {
                $changes['end_date'] = $project->end_date->copy()->addDays($cr->delay_days);
            }
            $project->update($changes);
            $cr->update(['status' => 'approved', 'client_approval_name' => $clientApprovalName, 'decided_at' => now(), 'decided_by' => $by->id]);
            Audit::log('project.change_approved', $cr, ['cost' => (float) $cr->cost_impact, 'price' => (float) $cr->price_impact, 'delay_days' => $cr->delay_days, 'client' => $clientApprovalName], $by->id);
        });
    }

    public function rejectChange(ProjectChangeRequest $cr, User $by): void
    {
        if ($cr->status !== 'proposed') {
            throw ValidationException::withMessages(['status' => __('Cette demande a déjà été traitée.')]);
        }
        $cr->update(['status' => 'rejected', 'decided_at' => now(), 'decided_by' => $by->id]);
        Audit::log('project.change_rejected', $cr, [], $by->id);
    }

    public function nextChangeReference(Project $project): string
    {
        return $project->code.'-M'.str_pad((string) ($project->changeRequests()->count() + 1), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Procès-verbal de réception : le PV signé (document M16) est verrouillé ; les réserves sont suivies.
     * La réception définitive exige la levée de toutes les réserves.
     */
    public function recordAcceptance(Project $project, string $type, array $data, array $reserves, User $by): ProjectAcceptance
    {
        if (! array_key_exists($type, ProjectAcceptance::TYPES)) {
            throw ValidationException::withMessages(['type' => __('Type de réception inconnu.')]);
        }
        if ($type === 'final' && $this->openReserves($project) > 0) {
            throw ValidationException::withMessages(['type' => __('Toutes les réserves doivent être levées avant la réception définitive.')]);
        }
        if ($type === 'final' && $reserves) {
            throw ValidationException::withMessages(['reserves' => __('La réception définitive se prononce sans réserve.')]);
        }

        return DB::transaction(function () use ($project, $type, $data, $reserves, $by) {
            $acc = $project->acceptances()->create([
                'type' => $type, 'accepted_on' => $data['accepted_on'] ?? today(), 'client_signatory' => $data['client_signatory'] ?? null,
                'document_id' => $data['document_id'] ?? null, 'user_id' => $by->id,
            ]);
            foreach (array_filter(array_map('trim', $reserves)) as $r) {
                $acc->reserves()->create(['description' => $r]);
            }
            if ($acc->document_id && ($doc = Document::query()->find($acc->document_id)) && ! $doc->isLocked()) {
                app(DocumentService::class)->lock($doc, $by);
            }
            if ($type === 'final') {
                $project->update(['status' => 'accepted']);
            }
            Audit::log('project.acceptance', $acc, ['type' => $type, 'reserves' => count($reserves)], $by->id);

            return $acc;
        });
    }

    public function liftReserve(ProjectReserve $reserve, User $by): void
    {
        if ($reserve->acceptance->project->isClosed()) {
            throw ValidationException::withMessages(['project' => __('Ce projet est clos : il est en lecture seule.')]);
        }
        $reserve->update(['lifted_at' => now(), 'lifted_by' => $by->id]);
        Audit::log('project.reserve_lifted', $reserve, [], $by->id);
    }

    public function openReserves(Project $project): int
    {
        return ProjectReserve::query()->whereNull('lifted_at')->whereHas('acceptance', fn ($q) => $q->where('project_id', $project->id))->count();
    }

    /** Clôture : bilan et retour d'expérience ; le projet devient en lecture seule et son bilan financier est figé. */
    public function close(Project $project, string $summary, string $lessons, User $by): void
    {
        if ($project->isClosed()) {
            throw ValidationException::withMessages(['status' => __('Ce projet est déjà clos.')]);
        }
        if (! $project->acceptances()->where('type', 'final')->exists()) {
            throw ValidationException::withMessages(['status' => __('La réception définitive doit être prononcée avant la clôture.')]);
        }
        if (blank($summary)) {
            throw ValidationException::withMessages(['closing_summary' => __('Le bilan est obligatoire.')]);
        }
        $p = $this->progress($project);
        $figures = [
            'contract_amount' => (float) $project->contract_amount,
            'budget_initial' => (float) $project->budgetLines()->sum('initial_amount'),
            'budget_final' => $p['budget'],
            'spent' => $p['spent'],
            'margin' => round((float) $project->contract_amount - $p['spent'], 2),
            'baseline_end_date' => $project->baseline_end_date?->toDateString(),
            'end_date' => $project->end_date?->toDateString(),
            'currency' => $project->currency,
        ];
        $project->update([
            'status' => 'closed', 'closed_at' => now(), 'closed_by' => $by->id,
            'closing_summary' => $summary, 'lessons_learned' => $lessons, 'final_figures' => $figures,
        ]);
        Audit::log('project.closed', $project, $figures, $by->id);
    }

    public function nextReportDate(string $frequency, Carbon|CarbonImmutable|null $from = null): ?Carbon
    {
        $from = Carbon::parse($from ?? today(config('elecinfo.timezone')));

        return match ($frequency) {
            'weekly' => $from->copy()->next(Carbon::MONDAY),
            'monthly' => $from->copy()->addMonthNoOverflow()->startOfMonth(),
            default => null,
        };
    }
}
