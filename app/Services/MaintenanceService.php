<?php

namespace App\Services;

use App\Filament\Resources\EquipmentResource;
use App\Models\ClientSite;
use App\Models\Equipment;
use App\Models\EquipmentFailure;
use App\Models\EquipmentPlanState;
use App\Models\MaintenanceContract;
use App\Models\MaintenancePlan;
use App\Models\Sequence;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\MaintenanceDue;
use App\Notifications\StaffAlert;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * GMAO (M11).
 * - Registre : chaque équipement est rattaché à un client et à un de ses sites ; QR code par jeton aléatoire.
 * - Ordres de travail = interventions M04 (préventives générées selon les plans, correctives à chaque panne).
 * - SLA : le contrat en vigueur fixe le délai d'arrivée ; un SLA dépassé est marqué et compté.
 * - Alertes : maintenance à venir (client et responsable), maintenance en retard, fin de garantie à 30 jours.
 */
class MaintenanceService
{
    public const WARRANTY_ALERT_DAYS = 30;

    public function register(array $data, ?User $by = null): Equipment
    {
        $site = ClientSite::query()->find($data['client_site_id'] ?? null);
        if (! $site || (int) $site->client_id !== (int) ($data['client_id'] ?? 0)) {
            throw ValidationException::withMessages(['client_site_id' => 'Le site doit appartenir au client de l\'équipement.']);
        }
        if (! empty($data['maintenance_contract_id'])
            && ! MaintenanceContract::query()->whereKey($data['maintenance_contract_id'])->where('client_id', $data['client_id'])->exists()) {
            throw ValidationException::withMessages(['maintenance_contract_id' => 'Le contrat doit être celui du client de l\'équipement.']);
        }

        return DB::transaction(function () use ($data, $by) {
            $eq = Equipment::query()->create([
                ...$data,
                'code' => Sequence::next('equipment', 'EQP'),
                'qr_token' => Str::random(32),
            ]);
            $this->syncPlanStates($eq);
            Audit::log('equipment.registered', $eq, ['code' => $eq->code, 'client' => $eq->client_id], $by?->id);

            return $eq;
        });
    }

    /** Crée les échéances des plans actifs qui s'appliquent au type de l'équipement. */
    public function syncPlanStates(Equipment $eq): void
    {
        $start = $eq->installed_on ?? today(config('elecinfo.timezone'));
        foreach (MaintenancePlan::query()->where('active', true)->where('equipment_type', $eq->type)->get() as $plan) {
            EquipmentPlanState::query()->firstOrCreate(
                ['equipment_id' => $eq->id, 'maintenance_plan_id' => $plan->id],
                ['next_due_on' => $this->firstDue($start, $plan)],
            );
        }
    }

    public function syncPlan(MaintenancePlan $plan): void
    {
        Equipment::query()->where('type', $plan->equipment_type)->where('status', '!=', 'decommissioned')->get()
            ->each(fn (Equipment $eq) => $this->syncPlanStates($eq));
    }

    private function firstDue(Carbon $start, MaintenancePlan $plan): Carbon
    {
        $due = $start->copy()->addDays($plan->interval_days);
        $today = today(config('elecinfo.timezone'));

        // Équipement ancien : première visite à planifier dans le délai de prévenance, pas dans le passé.
        return $due->lt($today) ? $today->copy()->addDays($plan->lead_days) : $due;
    }

    /** Panne signalée : ordre de travail correctif (intervention M04) et début d'indisponibilité. */
    public function reportFailure(Equipment $eq, string $description, string $priority, ?User $by = null, ?string $cause = null): Ticket
    {
        if ($eq->status === 'decommissioned') {
            throw ValidationException::withMessages(['equipment' => 'Cet équipement est hors parc.']);
        }

        return DB::transaction(function () use ($eq, $description, $priority, $by, $cause) {
            $ticket = app(TicketService::class)->create([
                'client_id' => $eq->client_id,
                'client_site_id' => $eq->client_site_id,
                'equipment_id' => $eq->id,
                'domain' => $this->domainFor($eq),
                'type' => 'corrective',
                'priority' => $priority,
                'title' => 'Panne : '.$eq->name.' ('.$eq->code.')',
                'description' => $description,
                'equipment' => trim($eq->name.' '.$eq->brand.' '.$eq->model),
                'site_address' => $eq->site?->address,
                'commune' => $eq->site?->commune,
                'source' => 'backoffice',
            ], $by);
            EquipmentFailure::query()->create(['equipment_id' => $eq->id, 'ticket_id' => $ticket->id, 'failed_at' => $ticket->created_at, 'cause' => $cause, 'description' => $description]);
            $eq->update(['status' => 'down']);

            return $ticket;
        });
    }

    /** Appelée à la création d'une intervention liée à un équipement : contrat et SLA. */
    public function applySla(Ticket $ticket): void
    {
        $eq = $ticket->equipmentItem;
        if (! $eq) {
            return;
        }
        $contract = $eq->activeContract();
        $ticket->forceFill([
            'maintenance_contract_id' => $contract?->id,
            'sla_response_due_at' => $contract ? $ticket->created_at->copy()->addHours($contract->response_hours) : $ticket->due_at,
        ])->saveQuietly();
    }

    /** Appelée à chaque changement de statut d'une intervention. */
    public function onTransition(Ticket $ticket, string $to): void
    {
        if (in_array($to, ['in_progress'], true) && ! $ticket->arrived_at) {
            $ticket->forceFill(['arrived_at' => now()])->saveQuietly();
            if ($ticket->sla_response_due_at && $ticket->arrived_at->gt($ticket->sla_response_due_at) && ! $ticket->sla_breached) {
                $ticket->forceFill(['sla_breached' => true])->saveQuietly();
                Audit::log('sla.breached', $ticket, ['due' => $ticket->sla_response_due_at->toIso8601String(), 'arrived' => $ticket->arrived_at->toIso8601String()]);
            }
        }
        if (! $ticket->equipment_id || $to !== 'resolved') {
            return;
        }
        $failure = EquipmentFailure::query()->where('ticket_id', $ticket->id)->whereNull('restored_at')->first();
        if ($failure) {
            $failure->update(['restored_at' => $ticket->resolved_at ?? now()]);
            if (! EquipmentFailure::query()->where('equipment_id', $ticket->equipment_id)->whereNull('restored_at')->exists()) {
                Equipment::query()->whereKey($ticket->equipment_id)->where('status', 'down')->update(['status' => 'in_service']);
            }
        }
        if ($ticket->type === 'preventive' && $ticket->maintenance_plan_id) {
            $state = EquipmentPlanState::query()->where('equipment_id', $ticket->equipment_id)->where('maintenance_plan_id', $ticket->maintenance_plan_id)->with('plan')->first();
            if ($state) {
                $done = ($ticket->resolved_at ?? now())->timezone(config('elecinfo.timezone'))->startOfDay();
                $state->update(['last_done_on' => $done, 'next_due_on' => $done->copy()->addDays($state->plan->interval_days), 'overdue_alerted_on' => null]);
            }
        }
    }

    public function tickIfDue(): void
    {
        if (Cache::add('maintenance.tick', now()->toIso8601String(), 3600)) {
            try {
                $this->run();
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** @return array{work_orders: int, overdue: int, warranties: int, sla: int} */
    public function run(): array
    {
        return [
            'work_orders' => $this->generatePreventive(),
            'overdue' => $this->alertOverdue(),
            'warranties' => $this->alertWarranties(),
            'sla' => $this->markSlaBreaches(),
        ];
    }

    /** Ordres de travail préventifs générés automatiquement selon les plans, dans le délai de prévenance. */
    public function generatePreventive(): int
    {
        $today = today(config('elecinfo.timezone'));
        $n = 0;
        $states = EquipmentPlanState::query()
            ->whereHas('plan', fn ($q) => $q->where('active', true))
            ->whereHas('equipment', fn ($q) => $q->where('status', '!=', 'decommissioned'))
            ->with(['plan', 'equipment.site', 'equipment.client'])->get();
        foreach ($states as $state) {
            if ($state->next_due_on->copy()->subDays($state->plan->lead_days)->gt($today)) {
                continue;
            }
            $open = Ticket::query()->where('equipment_id', $state->equipment_id)->where('maintenance_plan_id', $state->maintenance_plan_id)
                ->whereNotIn('status', ['resolved', 'closed', 'cancelled'])->exists();
            if ($open) {
                continue;
            }
            $eq = $state->equipment;
            $ticket = app(TicketService::class)->create([
                'client_id' => $eq->client_id,
                'client_site_id' => $eq->client_site_id,
                'equipment_id' => $eq->id,
                'maintenance_plan_id' => $state->maintenance_plan_id,
                'domain' => $this->domainFor($eq),
                'type' => 'preventive',
                'priority' => 'normal',
                'title' => 'Maintenance préventive : '.$state->plan->name.' — '.$eq->name.' ('.$eq->code.')',
                'description' => trim("Plan : {$state->plan->name}.\n".($state->plan->checklist ?? '')),
                'equipment' => trim($eq->name.' '.$eq->brand.' '.$eq->model),
                'site_address' => $eq->site?->address,
                'commune' => $eq->site?->commune,
                'scheduled_at' => $state->next_due_on->copy()->setTime(8, 0)->shiftTimezone(config('elecinfo.timezone'))->utc(),
                'duration_minutes' => $state->plan->duration_minutes,
                'source' => 'maintenance',
            ]);
            $ticket->setRelation('equipmentItem', $eq);
            $email = $eq->client->email;
            if ($email) {
                $this->safely(fn () => Notification::route('mail', $email)->notify(new MaintenanceDue($ticket)));
            }
            $this->safely(fn () => app(MessageService::class)->notify('maintenance_due', $eq->client, ['equipment' => $eq->name, 'date' => $state->next_due_on->format('d/m/Y'), 'reference' => $ticket->reference], $ticket)); // M17
            $this->alertManagers('Maintenance préventive à venir : '.$eq->name, $eq->client->name.' · prévue le '.$state->next_due_on->format('d/m/Y').' · '.$ticket->reference, $eq);
            Audit::log('maintenance.work_order', $ticket, ['plan' => $state->plan->name, 'due' => $state->next_due_on->toDateString()]);
            $n++;
        }

        return $n;
    }

    public function alertOverdue(): int
    {
        $today = today(config('elecinfo.timezone'));
        $n = 0;
        $late = EquipmentPlanState::query()->whereDate('next_due_on', '<', $today)->whereNull('overdue_alerted_on')
            ->whereHas('plan', fn ($q) => $q->where('active', true))
            ->whereHas('equipment', fn ($q) => $q->where('status', '!=', 'decommissioned'))->with(['plan', 'equipment.client'])->get();
        foreach ($late as $state) {
            $this->alertManagers('Maintenance en retard : '.$state->equipment->name, $state->equipment->client->name.' · « '.$state->plan->name.' » était due le '.$state->next_due_on->format('d/m/Y').'.', $state->equipment);
            $state->update(['overdue_alerted_on' => $today]);
            $n++;
        }

        return $n;
    }

    /** Alerte 30 jours avant la fin de chaque garantie (fabricant et ELECINFO), une seule fois. */
    public function alertWarranties(): int
    {
        $today = today(config('elecinfo.timezone'));
        $limit = $today->copy()->addDays(self::WARRANTY_ALERT_DAYS);
        $n = 0;
        foreach (['manufacturer' => 'fabricant', 'elecinfo' => 'ELECINFO'] as $kind => $label) {
            $col = $kind.'_warranty_until';
            $flag = $kind.'_warranty_alerted_on';
            $list = Equipment::query()->where('status', '!=', 'decommissioned')->whereNull($flag)
                ->whereDate($col, '>=', $today)->whereDate($col, '<=', $limit)->with('client')->get();
            foreach ($list as $eq) {
                $this->alertManagers('Fin de garantie '.$label.' dans moins de 30 jours : '.$eq->name, $eq->client->name.' · garantie jusqu\'au '.$eq->{$col}->format('d/m/Y').' · '.$eq->code, $eq);
                $eq->forceFill([$flag => $today])->saveQuietly();
                $n++;
            }
        }

        return $n;
    }

    /** Interventions dont le délai d'arrivée SLA est dépassé sans arrivée : marquées et signalées. */
    public function markSlaBreaches(): int
    {
        $list = Ticket::query()->whereNotNull('sla_response_due_at')->where('sla_response_due_at', '<', now())
            ->whereNull('arrived_at')->where('sla_breached', false)->whereNotIn('status', ['cancelled'])->with(['client', 'equipmentItem'])->get();
        foreach ($list as $t) {
            $t->forceFill(['sla_breached' => true])->saveQuietly();
            Audit::log('sla.breached', $t, ['due' => $t->sla_response_due_at->toIso8601String()]);
            if ($t->equipmentItem) {
                $this->alertManagers('SLA dépassé : '.$t->reference, $t->client->name.' · arrivée attendue avant le '.$t->sla_response_due_at->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i').'.', $t->equipmentItem);
            }
        }

        return $list->count();
    }

    private function alertManagers(string $title, string $body, Equipment $eq): void
    {
        $url = EquipmentResource::getUrl('view', ['record' => $eq], panel: 'admin');
        foreach (User::role('responsable_technique')->where('is_active', true)->get() as $u) {
            $this->safely(fn () => $u->notify(new StaffAlert($title, $body, $url)));
        }
    }

    private function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            report($e); // e-mail indisponible : ne bloque pas l'automatisme
        }
    }

    private function domainFor(Equipment $eq): string
    {
        return match ($eq->type) {
            'onduleur', 'panneaux_solaires', 'batteries' => 'solaire',
            'reseau_informatique', 'serveur' => 'informatique',
            'videosurveillance' => 'electronique',
            'automate' => 'automatisation',
            default => 'electricite',
        };
    }
}
