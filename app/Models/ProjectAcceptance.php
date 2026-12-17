<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOpenProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Procès-verbal de réception (provisoire ou définitive). */
class ProjectAcceptance extends Model
{
    use BelongsToOpenProject;

    public const TYPES = ['provisional' => 'Réception provisoire', 'final' => 'Réception définitive'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['accepted_on' => 'date'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function reserves(): HasMany
    {
        return $this->hasMany(ProjectReserve::class);
    }
}
