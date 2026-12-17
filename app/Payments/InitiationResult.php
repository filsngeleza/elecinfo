<?php

namespace App\Payments;

final class InitiationResult
{
    public function __construct(
        public readonly string $providerReference,
        public readonly ?string $redirectUrl = null, // page hébergée par le prestataire (carte) ou de confirmation
        public readonly ?string $message = null,      // ex. « Confirmez le paiement sur votre téléphone »
    ) {}
}
