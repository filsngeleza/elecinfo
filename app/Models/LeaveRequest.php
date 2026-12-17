<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Demande d'absence ou de congé (M14). Un congé validé bloque l'affectation sur sa période. */
class LeaveRequest extends Model
{
    public const TYPES = ['annual' => 'Congé annuel', 'sick' => 'Maladie', 'family' => 'Événement familial', 'unpaid' => 'Congé sans solde', 'other' => 'Autre absence'];

    public const STATUSES = ['requested' => 'Demandée', 'approved' => 'Validée', 'rejected' => 'Refusée', 'cancelled' => 'Annulée'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'requested'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Congés validés qui chevauchent la période [from, to]. */
    public function scopeApprovedOverlapping(Builder $q, string $from, string $to): Builder
    {
        return $q->where('status', 'approved')->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from);
    }

    public function days(): int
    {
        return (int) $this->starts_on->diffInDays($this->ends_on) + 1;
    }
}
