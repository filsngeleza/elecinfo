<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Trace d'une révision de budget (jamais modifiée). */
class ProjectBudgetRevision extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Une révision de budget ne se modifie pas.'));
        static::deleting(fn () => throw new \LogicException('Une révision de budget ne se supprime pas.'));
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(ProjectBudgetLine::class, 'project_budget_line_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
