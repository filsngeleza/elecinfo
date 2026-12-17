<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOpenProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectRisk extends Model
{
    use BelongsToOpenProject;

    public const STATUSES = ['open' => 'Ouvert', 'mitigated' => 'Maîtrisé', 'closed' => 'Clos'];

    /** Criticité (probabilité × impact) à partir de laquelle un risque est « élevé ». */
    public const HIGH_SCORE = 12;

    protected $guarded = ['id'];

    public function score(): int
    {
        return (int) $this->probability * (int) $this->impact;
    }

    public function isHigh(): bool
    {
        return $this->status === 'open' && $this->score() >= self::HIGH_SCORE;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
