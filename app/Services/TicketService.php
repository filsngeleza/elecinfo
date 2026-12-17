<?php

namespace App\Services;

use App\Models\Sequence;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketStatusChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/** Interventions techniques (M04) : numéro unique, priorité et délai cible, transitions contrôlées, historique. */
class TicketService
{
    public function create(array $data, ?User $by = null): Ticket
    {
        return DB::transaction(function () use ($data, $by) {
            $priority = $data['priority'] ?? 'normal';
            $ticket = Ticket::query()->create([
                ...$data,
                'reference' => Sequence::next('ticket', 'INT'),
                'status' => 'new',
                'priority' => $priority,
                'due_at' => now()->addHours(Ticket::TARGET_HOURS[$priority] ?? 72),
                'user_id' => $data['user_id'] ?? $by?->id,
            ]);
            $ticket->events()->create(['user_id' => $by?->id, 'to_status' => 'new', 'note' => 'Demande enregistrée.']);
            if ($ticket->equipment_id) {
                app(MaintenanceService::class)->applySla($ticket); // M11 : contrat et délai d'arrivée SLA
            }

            return $ticket;
        });
    }

    public function transition(Ticket $ticket, string $to, ?User $by = null, ?string $note = null, bool $visibleToClient = true): Ticket
    {
        if (! $ticket->canTransitionTo($to)) {
            throw ValidationException::withMessages(['status' => 'Transition non autorisée : '.(Ticket::STATUSES[$ticket->status] ?? $ticket->status).' → '.(Ticket::STATUSES[$to] ?? $to).'.']);
        }
        if ($to === 'planned' && ! $ticket->scheduled_at) {
            throw ValidationException::withMessages(['scheduled_at' => 'Indiquez la date et l\'heure de l\'intervention avant de la planifier.']);
        }
        if ($to === 'planned') {
            app(HrService::class)->assertAssignable($ticket->technicians()->pluck('users.id')->map(fn ($v) => (int) $v)->all(), $ticket->scheduled_at, $ticket->required_clearance);
        }
        if ($to === 'resolved' && blank($ticket->resolution) && blank($note)) {
            throw ValidationException::withMessages(['resolution' => 'Décrivez la résolution avant de marquer l\'intervention comme résolue.']);
        }

        $from = $ticket->status;
        $ticket->status = $to;
        if ($to === 'resolved') {
            $ticket->resolved_at = now();
            $ticket->resolution = $ticket->resolution ?: $note;
        }
        if ($to === 'closed') {
            $ticket->closed_at = now();
        }
        $ticket->save();
        $ticket->events()->create(['user_id' => $by?->id, 'from_status' => $from, 'to_status' => $to, 'note' => $note, 'visible_to_client' => $visibleToClient]);
        Audit::log('ticket.status', $ticket, ['from' => $from, 'to' => $to], $by?->id);
        app(MaintenanceService::class)->onTransition($ticket, $to); // M11 : arrivée, SLA, remise en service, plan préventif

        $email = $ticket->client->email;
        if ($visibleToClient && $email && in_array($to, ['planned', 'en_route', 'resolved', 'closed'], true)) {
            Notification::route('mail', $email)->notify(new TicketStatusChanged($ticket));
        }

        return $ticket;
    }

    public function assign(Ticket $ticket, array $technicianIds, User $by): void
    {
        app(HrService::class)->assertAssignable($technicianIds, $ticket->scheduled_at, $ticket->required_clearance); // M14 : congés, habilitations
        $ticket->technicians()->sync($technicianIds);
        $ticket->events()->create(['user_id' => $by->id, 'note' => 'Techniciens affectés : '.User::query()->whereIn('id', $technicianIds)->pluck('name')->implode(', '), 'visible_to_client' => false]);
        Audit::log('ticket.assigned', $ticket, ['technicians' => $technicianIds], $by->id);
    }
}
