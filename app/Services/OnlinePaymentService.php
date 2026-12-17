<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Models\OnlineRefund;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Sequence;
use App\Models\User;
use App\Payments\GatewayManager;
use App\Payments\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Paiements en ligne (M09), indépendants du prestataire.
 * - Le client paie une facture depuis un lien signé ; la carte passe par la page hébergée du prestataire.
 * - Les notifications signées sont vérifiées ; une signature invalide est rejetée et journalisée.
 * - Idempotence : une même notification (ou une transaction déjà réglée) ne crée qu'un seul encaissement.
 * - Un paiement réussi devient un encaissement M08, rapproché automatiquement de sa facture.
 * - Un remboursement génère un avoir et une trace d'audit.
 */
class OnlinePaymentService
{
    public function __construct(
        private GatewayManager $gateways,
        private PaymentService $payments,
        private InvoiceService $invoices,
    ) {}

    /** Lien signé (et daté) vers la page de paiement d'une facture, à transmettre au client. */
    public function link(Invoice $invoice): string
    {
        if (! in_array($invoice->type, Invoice::REVENUE_TYPES, true) || $invoice->isDraft()) {
            throw ValidationException::withMessages(['invoice' => 'Seule une facture émise peut être payée.']);
        }
        $locale = $invoice->client->locale ?: 'fr';

        return URL::temporarySignedRoute($locale.'.invoices.pay', now()->addDays((int) config('payments.link_days', 30)), ['invoice' => $invoice->id]);
    }

    /** Démarre un paiement : crée la transaction et renvoie l'URL vers laquelle rediriger le client. */
    public function start(Invoice $invoice, string $method, ?string $operator, ?string $phone, string $returnUrlPattern): array
    {
        $gateway = $this->gateways->activeOrFail();
        if (! in_array($invoice->status, ['issued', 'partially_paid'], true) || ! in_array($invoice->type, Invoice::REVENUE_TYPES, true) || (float) $invoice->balance <= 0) {
            throw ValidationException::withMessages(['invoice' => __('Cette facture n\'attend pas de paiement.')]);
        }
        if (! in_array($method, $gateway->methods(), true)) {
            throw ValidationException::withMessages(['method' => __('Moyen de paiement non disponible.')]);
        }
        if ($method === 'mobile_money') {
            if (! isset(config('payments.mobile_operators')[$operator ?? ''])) {
                throw ValidationException::withMessages(['operator' => __('Choisissez votre opérateur.')]);
            }
            $phone = preg_replace('/[^\d+]/', '', (string) $phone);
            if (! preg_match('/^\+?\d{9,15}$/', $phone)) {
                throw ValidationException::withMessages(['phone' => __('Numéro de téléphone invalide.')]);
            }
        } else {
            $operator = $phone = null;
        }

        $op = OnlinePayment::query()->create([
            'uuid' => (string) Str::uuid(),
            'invoice_id' => $invoice->id,
            'client_id' => $invoice->client_id,
            'gateway' => $gateway->name(),
            'method' => $method,
            'operator' => $operator,
            'phone' => $phone,
            'amount' => $invoice->balance,
            'currency' => $invoice->currency,
            'status' => 'pending',
        ]);
        $result = $gateway->initiate($op, str_replace('__UUID__', $op->uuid, $returnUrlPattern));
        $op->update(['provider_reference' => $result->providerReference]);
        Audit::log('online_payment.started', $op, ['invoice' => $invoice->number, 'method' => $method, 'operator' => $operator, 'amount' => $op->amount]);

        return ['payment' => $op, 'redirect' => $result->redirectUrl, 'message' => $result->message];
    }

    /** Traite une notification du prestataire. Renvoie le code HTTP à répondre. */
    public function handleWebhook(string $gatewayName, Request $request): int
    {
        $gateway = $this->gateways->get($gatewayName);
        if (! $gateway) {
            return 404;
        }
        $log = fn (array $attrs) => PaymentWebhookEvent::query()->create([
            'gateway' => $gatewayName,
            'payload' => Str::limit($request->getContent(), 4000, ''),
            'ip' => $request->ip(),
            ...$attrs,
        ]);

        if (! $gateway->verifyWebhook($request)) {
            $event = $log(['signature_valid' => false, 'result' => 'rejected']);
            Audit::log('online_payment.webhook_rejected', $event, ['gateway' => $gatewayName, 'ip' => $request->ip()]);

            return 401;
        }

        $evt = $gateway->parseWebhook($request);

        return DB::transaction(function () use ($gatewayName, $evt, $log) {
            if ($evt->eventId !== '' && PaymentWebhookEvent::query()->where('gateway', $gatewayName)->where('event_id', $evt->eventId)->where('result', 'processed')->exists()) {
                $log(['signature_valid' => true, 'event_id' => $evt->eventId, 'result' => 'duplicate']);

                return 200;
            }
            $op = OnlinePayment::query()->where('gateway', $gatewayName)->where('provider_reference', $evt->providerReference)->lockForUpdate()->first();
            if (! $op) {
                $log(['signature_valid' => true, 'event_id' => $evt->eventId, 'result' => 'unknown_transaction']);

                return 200;
            }
            if ($op->status !== 'pending') {
                // Transaction déjà traitée (autre notification pour le même paiement) : rien de plus.
                $log(['signature_valid' => true, 'event_id' => $evt->eventId, 'result' => 'duplicate', 'online_payment_id' => $op->id]);

                return 200;
            }

            if ($evt->status === WebhookEvent::SUCCEEDED) {
                if (abs($evt->amount - (float) $op->amount) > 0.01 || strtoupper($evt->currency) !== $op->currency) {
                    $op->update(['status' => 'failed', 'failure_reason' => 'Montant ou devise notifiés différents de la transaction.']);
                    $log(['signature_valid' => true, 'event_id' => $evt->eventId, 'result' => 'ignored', 'online_payment_id' => $op->id]);
                    Audit::log('online_payment.amount_mismatch', $op, ['notified' => $evt->amount.' '.$evt->currency]);

                    return 200;
                }
                $this->settle($op);
            } else {
                $op->update(['status' => 'failed', 'failure_reason' => Str::limit((string) $evt->failureReason, 250), 'completed_at' => now()]);
                Audit::log('online_payment.failed', $op, ['reason' => $evt->failureReason]);
            }
            $log(['signature_valid' => true, 'event_id' => $evt->eventId, 'result' => 'processed', 'online_payment_id' => $op->id]);

            return 200;
        });
    }

    /** Paiement confirmé : encaissement M08 créé et rapproché automatiquement de la facture. */
    private function settle(OnlinePayment $op): void
    {
        $invoice = $op->invoice()->lockForUpdate()->first();
        $payment = $this->payments->record([
            'received_on' => today(config('elecinfo.timezone'))->toDateString(),
            'method' => $op->method === 'card' ? 'card' : 'mobile_money',
            'currency' => $op->currency,
            'amount' => $op->amount,
            'client_id' => $op->client_id,
            'external_reference' => $op->gateway.' '.$op->provider_reference,
            'notes' => $op->operator ? (config('payments.mobile_operators')[$op->operator] ?? $op->operator) : null,
        ], null, in_array($invoice->status, ['issued', 'partially_paid'], true) ? $invoice : null, true);
        $op->update(['status' => 'succeeded', 'payment_id' => $payment->id, 'completed_at' => now()]);
        Audit::log('online_payment.succeeded', $op, ['payment' => $payment->reference, 'invoice' => $invoice->number]);
    }

    /**
     * Remboursement total ou partiel via le prestataire. Génère un avoir sur la facture et un encaissement négatif
     * (sortie d'argent) qui neutralise le crédit du client.
     */
    public function refund(OnlinePayment $op, float $amount, string $reason, User $by): OnlineRefund
    {
        if (! $by->can('finance.refunds')) {
            throw ValidationException::withMessages(['refund' => 'Vous n\'êtes pas autorisé à rembourser un paiement.']);
        }
        $amount = round($amount, 2);
        if ($amount <= 0 || $amount > $op->refundable() + 0.005) {
            throw ValidationException::withMessages(['amount' => 'Montant remboursable : '.money($op->refundable(), $op->currency, 'fr').'.']);
        }
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Le motif du remboursement est obligatoire.']);
        }
        $gateway = $this->gateways->get($op->gateway) ?? throw ValidationException::withMessages(['refund' => 'Prestataire inconnu.']);
        $result = $gateway->refund($op, $amount, $reason);
        if (! $result->ok) {
            $refund = $op->refunds()->create(['amount' => $amount, 'reason' => $reason, 'status' => 'failed', 'error' => Str::limit((string) $result->error, 250), 'user_id' => $by->id]);
            Audit::log('online_payment.refund_failed', $op, ['amount' => $amount, 'error' => $result->error], $by->id);
            throw ValidationException::withMessages(['refund' => 'Le prestataire a refusé le remboursement : '.$result->error]);
        }

        return DB::transaction(function () use ($op, $amount, $reason, $by, $result) {
            $invoice = $op->invoice;
            $credit = $this->invoices->creditNote($invoice, $amount, 'Remboursement du paiement en ligne '.$op->provider_reference.' : '.$reason, $by);

            // Sortie d'argent : encaissement négatif rattaché à la facture.
            $out = Payment::query()->create([
                'reference' => Sequence::next('payment', 'ENC'),
                'client_id' => $op->client_id,
                'received_on' => today(config('elecinfo.timezone'))->toDateString(),
                'method' => $op->method === 'card' ? 'card' : 'mobile_money',
                'external_reference' => 'Remboursement '.$result->providerReference,
                'currency' => $op->currency,
                'exchange_rate' => $credit->exchange_rate,
                'amount' => -$amount,
                'allocated' => -$amount,
                'status' => 'matched',
                'notes' => $reason,
                'recorded_by' => $by->id,
            ]);
            $out->allocations()->create(['invoice_id' => $invoice->id, 'amount' => -$amount, 'invoice_amount' => -$amount, 'user_id' => $by->id]);
            $this->invoices->refreshBalance($invoice->refresh());

            $refunded = round((float) $op->refunded_amount + $amount, 2);
            $op->update(['refunded_amount' => $refunded, 'status' => $refunded >= (float) $op->amount - 0.005 ? 'refunded' : 'partially_refunded']);
            $refund = $op->refunds()->create(['amount' => $amount, 'reason' => $reason, 'status' => 'succeeded', 'provider_reference' => $result->providerReference, 'credit_note_id' => $credit->id, 'user_id' => $by->id]);
            Audit::log('online_payment.refunded', $op, ['amount' => $amount, 'credit_note' => $credit->number, 'reason' => $reason], $by->id);

            return $refund;
        });
    }
}
