<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOpenProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/** Ligne de budget par lot et par nature. Après validation du budget, le montant ne change que par une révision tracée. */
class ProjectBudgetLine extends Model
{
    use BelongsToOpenProject;

    protected $guarded = ['id'];

    /** Positionné par ProjectService::reviseBudgetLine uniquement. */
    public bool $revisionInProgress = false;

    protected function casts(): array
    {
        return ['initial_amount' => 'decimal:2', 'amount' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::saving(function (ProjectBudgetLine $l) {
            $frozen = $l->owningProject()?->isBudgetFrozen();
            if (! $frozen) {
                $l->initial_amount = $l->amount;

                return;
            }
            if (! $l->exists && ! $l->revisionInProgress) {
                throw ValidationException::withMessages(['amount' => __('Budget validé : ajoutez une ligne par une révision ou une demande de modification.')]);
            }
            if ($l->exists && ($l->isDirty('initial_amount') || ($l->isDirty('amount') && ! $l->revisionInProgress))) {
                throw ValidationException::withMessages(['amount' => __('Budget validé : le montant ne change que par une révision tracée.')]);
            }
        });
        static::deleting(function (ProjectBudgetLine $l) {
            if ($l->owningProject()?->isBudgetFrozen()) {
                throw ValidationException::withMessages(['amount' => __('Budget validé : une ligne ne peut plus être supprimée.')]);
            }
        });
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(ProjectPhase::class, 'project_phase_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ProjectBudgetRevision::class)->latest('id');
    }
}
