<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Heures déclarées hors interventions (M14) ; les heures d'intervention viennent du pointage technicien. */
class WorkLog extends Model
{
    public const ACTIVITIES = ['bureau' => 'Bureau', 'atelier' => 'Atelier', 'chantier' => 'Chantier', 'formation' => 'Formation', 'deplacement' => 'Déplacement', 'autre' => 'Autre'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['worked_on' => 'date', 'hours' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
