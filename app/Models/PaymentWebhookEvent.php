<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentWebhookEvent extends Model
{
    public const RESULTS = [
        'processed' => 'Traitée',
        'duplicate' => 'Doublon ignoré',
        'rejected' => 'Rejetée (signature invalide)',
        'unknown_transaction' => 'Transaction inconnue',
        'ignored' => 'Ignorée',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['signature_valid' => 'boolean'];
    }

    public function onlinePayment(): BelongsTo
    {
        return $this->belongsTo(OnlinePayment::class);
    }
}
