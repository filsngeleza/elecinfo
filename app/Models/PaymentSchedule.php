<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Échéance d'un plan de paiement : date, montant et statut. */
class PaymentSchedule extends Model
{
    public const STATUSES = ['pending' => 'À venir', 'partial' => 'Partiellement payée', 'paid' => 'Payée'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function isLate(): bool
    {
        return $this->status !== 'paid' && $this->due_on->lt(today(config('elecinfo.timezone')));
    }

    public function statusLabel(): string
    {
        return $this->isLate() ? 'En retard' : self::STATUSES[$this->status];
    }
}
