<?php

namespace App\Payments\Gateways;

use App\Models\OnlinePayment;
use App\Payments\InitiationResult;
use App\Payments\PaymentGateway;
use App\Payments\RefundResult;
use App\Payments\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Simulateur local de prestataire, pour le développement et les tests uniquement (refusé en production).
 * Il reproduit le parcours réel : page « hébergée », notification signée HMAC-SHA256 horodatée, remboursement.
 */
class SandboxGateway implements PaymentGateway
{
    public const SIGNATURE_HEADER = 'X-Sandbox-Signature';

    public const TIMESTAMP_HEADER = 'X-Sandbox-Timestamp';

    public const TOLERANCE = 300; // secondes

    public function name(): string
    {
        return 'sandbox';
    }

    public function available(): bool
    {
        return ! app()->isProduction();
    }

    public function methods(): array
    {
        return ['mobile_money', 'card'];
    }

    public function initiate(OnlinePayment $payment, string $returnUrl): InitiationResult
    {
        return new InitiationResult(
            providerReference: 'SBX-'.Str::upper(Str::random(12)),
            redirectUrl: route('payments.sandbox', ['payment' => $payment->uuid]),
            message: $payment->method === 'mobile_money' ? __('Confirmez le paiement sur votre téléphone.') : null,
        );
    }

    public function secret(): string
    {
        return (string) (config('payments.sandbox_secret') ?: hash('sha256', config('app.key').'|payments-sandbox'));
    }

    public function sign(string $body, int $timestamp): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $this->secret());
    }

    public function verifyWebhook(Request $request): bool
    {
        $ts = (int) $request->header(self::TIMESTAMP_HEADER);
        $sig = (string) $request->header(self::SIGNATURE_HEADER);
        if ($ts <= 0 || abs(time() - $ts) > self::TOLERANCE || $sig === '') {
            return false;
        }

        return hash_equals($this->sign($request->getContent(), $ts), $sig);
    }

    public function parseWebhook(Request $request): WebhookEvent
    {
        $d = json_decode($request->getContent(), true) ?: [];

        return new WebhookEvent(
            eventId: (string) ($d['event_id'] ?? ''),
            providerReference: (string) ($d['reference'] ?? ''),
            status: ($d['status'] ?? '') === 'success' ? WebhookEvent::SUCCEEDED : WebhookEvent::FAILED,
            amount: (float) ($d['amount'] ?? 0),
            currency: (string) ($d['currency'] ?? ''),
            failureReason: $d['reason'] ?? null,
        );
    }

    /** Construit une notification signée, telle que l'enverrait le prestataire. */
    public function buildWebhook(OnlinePayment $payment, bool $success, ?string $eventId = null): Request
    {
        $body = json_encode([
            'event_id' => $eventId ?? 'evt_'.Str::random(16),
            'reference' => $payment->provider_reference,
            'status' => $success ? 'success' : 'failed',
            'amount' => (float) $payment->amount,
            'currency' => $payment->currency,
            'reason' => $success ? null : 'Solde insuffisant (simulation)',
        ]);
        $ts = time();

        return Request::create('/webhooks/paiements/sandbox', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_'.strtoupper(str_replace('-', '_', self::SIGNATURE_HEADER)) => $this->sign($body, $ts),
            'HTTP_'.strtoupper(str_replace('-', '_', self::TIMESTAMP_HEADER)) => (string) $ts,
        ], $body);
    }

    public function refund(OnlinePayment $payment, float $amount, string $reason): RefundResult
    {
        return new RefundResult(true, 'SBX-RF-'.Str::upper(Str::random(10)));
    }
}
