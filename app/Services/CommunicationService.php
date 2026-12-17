<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Models\ProjectMilestone;
use App\Models\Ticket;
use App\Notifications\AppointmentReminder;
use App\Notifications\MilestoneReached;
use App\Notifications\PaymentReminder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Communications automatiques au client (M17), évaluées au plus une fois par heure (pas de processus permanent sur OVH) :
 * - rappel de rendez-vous 24 h avant une intervention planifiée ;
 * - relances des factures échues aux paliers J+1, J+15, J+30 (paramétrables), un seul palier par passage ;
 * - jalon de projet visible du client atteint (déclenché à l'enregistrement du jalon).
 */
class CommunicationService
{
    public function __construct(private MessageService $messages) {}

    public function tickIfDue(): void
    {
        if (Cache::add('communication.tick', now()->toIso8601String(), 3600)) {
            try {
                $this->run();
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** @return array{reminders: int, dunning: int, campaigns: int} */
    public function run(): array
    {
        return ['reminders' => $this->appointmentReminders(), 'dunning' => $this->paymentReminders(), 'campaigns' => app(CampaignService::class)->sendPending()];
    }

    public function appointmentReminders(): int
    {
        $hours = (int) config('messaging.reminder_hours', 24);
        $n = 0;
        $tickets = Ticket::query()->whereIn('status', ['planned'])->whereNull('reminder_sent_at')
            ->where('scheduled_at', '>', now())->where('scheduled_at', '<=', now()->addHours($hours))->with('client')->get();
        foreach ($tickets as $t) {
            $client = $t->client;
            $l = $t->locale ?: ($client?->locale ?: 'fr');
            $at = $t->scheduled_at->timezone(config('elecinfo.timezone'));
            $t->forceFill(['reminder_sent_at' => now()])->saveQuietly();
            $this->messages->mail('appointment_reminder', $client?->email, $client, $t, new AppointmentReminder($t, $l), 'Rappel : intervention '.$t->reference.' le '.$at->format('d/m/Y H:i'));
            if ($client) {
                $this->messages->notify('appointment_reminder', $client, ['reference' => $t->reference, 'date' => $at->format('d/m/Y'), 'time' => $at->format('H:i')], $t, $l);
            }
            $n++;
        }

        return $n;
    }

    /** @return list<int> */
    public function dunningSteps(): array
    {
        $raw = settings('dunning_days');
        $raw = ($raw === null || $raw === '') ? (string) config('messaging.dunning_days') : (string) $raw; // « 0 » : relances désactivées
        $steps = array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,;]+/', $raw)), fn ($d) => $d > 0 && $d <= 365)));
        sort($steps);

        return $steps;
    }

    public function paymentReminders(): int
    {
        $steps = $this->dunningSteps();
        if (! $steps) {
            return 0;
        }
        $today = today(config('elecinfo.timezone'));
        $n = 0;
        $invoices = Invoice::query()->whereIn('type', Invoice::REVENUE_TYPES)->whereIn('status', ['issued', 'partially_paid'])->where('balance', '>', 0)
            ->whereNotNull('due_on')->whereDate('due_on', '<', $today->toDateString())->with('client')->get();
        foreach ($invoices as $inv) {
            $late = (int) round(Carbon::parse($inv->due_on->toDateString())->diffInDays(Carbon::parse($today->toDateString()))); // jours calendaires
            $sent = InvoiceReminder::query()->where('invoice_id', $inv->id)->pluck('step')->all();
            $due = collect($steps)->filter(fn ($s) => $s <= $late)->max(); // palier le plus élevé atteint
            if (! $due || collect($sent)->contains(fn ($s) => $s >= $due)) {
                continue;
            }
            InvoiceReminder::query()->create(['invoice_id' => $inv->id, 'step' => $due, 'sent_at' => now()]);
            $client = $inv->client;
            $l = $client?->locale ?: 'fr';
            $link = rescue(fn () => app(OnlinePaymentService::class)->link($inv), null, false);
            $this->messages->mail('payment_reminder', $client?->email, $client, $inv, new PaymentReminder($inv, $due, $link, $l), 'Relance J+'.$due.' : facture '.$inv->number);
            if ($client) {
                $this->messages->notify('payment_reminder', $client, ['reference' => $inv->number, 'amount' => money((float) $inv->balance, $inv->currency, $l), 'date' => $inv->due_on->format('d/m/Y')], $inv, $l);
            }
            Audit::log('invoice.reminder', $inv, ['step' => $due]);
            $n++;
        }

        return $n;
    }

    public function milestoneReached(ProjectMilestone $m): void
    {
        $m->forceFill(['client_notified_at' => now()])->saveQuietly();
        $project = $m->project()->with('client')->first();
        $client = $project?->client;
        if (! $client) {
            return;
        }
        $l = $client->locale ?: 'fr';
        $this->messages->mail('milestone_reached', $client->email, $client, $m, new MilestoneReached($m->setRelation('project', $project), $l), 'Projet '.$project->code.' : '.$m->name);
        $this->messages->notify('milestone_reached', $client, ['reference' => $project->code, 'milestone' => $m->name], $m, $l);
    }
}
