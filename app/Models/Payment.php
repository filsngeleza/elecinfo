<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Encaissement reçu. Tant qu'il n'est pas entièrement rapproché de factures, il reste dans la file de traitement. */
class Payment extends Model
{
    public const METHODS = [
        'cash' => 'Espèces',
        'bank' => 'Virement bancaire',
        'mobile_money' => 'Mobile money',
        'cheque' => 'Chèque',
        'card' => 'Carte',
        'other' => 'Autre',
    ];

    public const STATUSES = ['unmatched' => 'Non rapproché', 'partial' => 'Partiellement rapproché', 'matched' => 'Rapproché'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['received_on' => 'date', 'amount' => 'decimal:2', 'allocated' => 'decimal:2', 'exchange_rate' => 'decimal:4'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function unallocated(): float
    {
        return round((float) $this->amount - (float) $this->allocated, 2);
    }
}
