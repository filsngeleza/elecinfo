<?php

namespace App\Payments;

final class RefundResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly ?string $providerReference = null,
        public readonly ?string $error = null,
    ) {}
}
