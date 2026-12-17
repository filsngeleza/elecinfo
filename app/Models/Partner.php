<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Services\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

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

    public const CATEGORIES = ['technique' => 'Partenaire technique', 'commercial' => 'Partenaire commercial'];

    /** L'autorisation d'affichage et la visibilité sont tracées dans le journal d'audit à chaque changement. */
    protected static function booted(): void
    {
        static::saved(function (Partner $p) {
            if ($p->wasChanged(['display_authorized_at', 'authorization_reference', 'is_visible']) || $p->wasRecentlyCreated) {
                Audit::log('partner.authorization', $p, [
                    'authorized_at' => $p->display_authorized_at?->toDateString(),
                    'reference' => $p->authorization_reference,
                    'visible' => $p->is_visible,
                ]);
            }
        });
    }

    public function contracts(): MorphMany
    {
        return $this->morphMany(ThirdPartyContract::class, 'contractable');
    }

    public function authorizationStatus(): string
    {
        return match (true) {
            ! $this->display_authorized_at => 'Sans autorisation : non publiable',
            $this->is_visible => 'Autorisé et affiché',
            default => 'Autorisé, non affiché',
        };
    }

    public function logo(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'logo_id');
    }
}
