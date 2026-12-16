<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Partner extends Model
{
    use HasTranslations;

    protected array $translatable = ['description'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['display_authorized_at' => 'date', 'is_visible' => 'boolean'];
    }

    /** Règle M01 : un partenaire n'est affiché que si son autorisation d'affichage est enregistrée. */
    public function scopeDisplayable(Builder $q): Builder
    {
        return $q->where('is_visible', true)->whereNotNull('display_authorized_at')->orderBy('position');
    }

    public function logo(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'logo_id');
    }
}
