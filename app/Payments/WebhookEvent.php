<?php

namespace App\Payments;

final class WebhookEvent
{
    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    public function __construct(
        public readonly string $eventId,            // identifiant unique de la notification (idempotence)
        public readonly string $providerReference,  // transaction chez le prestataire
        public readonly string $status,             // succeeded | failed
        public readonly float $amount,
        public readonly string $currency,
        public readonly ?string $failureReason = null,
    ) {}
}
