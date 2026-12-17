<?php

namespace App\Payments;

use Illuminate\Validation\ValidationException;

/** Choisit l'adaptateur du prestataire configuré. */
class GatewayManager
{
    public function enabled(): bool
    {
        return (bool) config('payments.enabled') && $this->active()?->available();
    }

    public function active(): ?PaymentGateway
    {
        return $this->get((string) config('payments.gateway'));
    }

    public function get(string $name): ?PaymentGateway
    {
        $class = config('payments.gateways.'.$name);

        return $class ? app($class) : null;
    }

    public function activeOrFail(): PaymentGateway
    {
        if (! $this->enabled()) {
            throw ValidationException::withMessages(['payment' => __('Le paiement en ligne n\'est pas disponible pour le moment.')]);
        }

        return $this->active();
    }
}
