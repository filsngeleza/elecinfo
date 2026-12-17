<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\Publishable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Throwable;

/**
 * Pop-up publicitaire du site public.
 * Un seul pop-up s'affiche à la fois : le premier publié (ordre, puis le plus récent) qui cible la page.
 * Les dates de publication sont évaluées à la requête (pas de cron, hébergement OVH Pro).
 */
class Popup extends Model
{
    use HasTranslations, Publishable;

    public const PAGES = ['all' => 'Toutes les pages', 'home' => 'Page d\'accueil uniquement'];

    public const FREQUENCIES = [
        'session' => 'Une fois par visite',
        'daily' => 'Une fois par jour',
        'weekly' => 'Une fois par semaine',
        'once' => 'Une seule fois par visiteur',
    ];

    /** Durée (heures) pendant laquelle un pop-up fermé reste masqué, selon la fréquence. 0 = jusqu'à la fin de la visite. */
    public const HIDE_HOURS = ['session' => 0, 'daily' => 24, 'weekly' => 168, 'once' => 24 * 3650];

    protected array $translatable = ['title', 'body', 'cta_label'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_demo' => 'boolean', 'delay_seconds' => 'integer'];
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_id');
    }

    /** Pop-up à afficher sur la page courante, ou null. Ne casse jamais l'affichage du site. */
    public static function forPage(bool $isHome): ?self
    {
        try {
            return static::query()->published()
                ->when(! $isHome, fn ($q) => $q->where('pages', 'all'))
                ->with('image')
                ->orderBy('position')->orderByDesc('id')
                ->first();
        } catch (Throwable) {
            return null;
        }
    }

    /** Lien suivi : compte le clic puis redirige vers la destination. Null si pas de bouton. */
    public function trackedUrl(): ?string
    {
        return $this->cta_url ? route('popup.click', $this) : null;
    }

    /** Clé de stockage côté navigateur : change quand le pop-up est modifié, pour le réafficher. */
    public function storageKey(): string
    {
        return 'elecinfo-popup-'.$this->id.'-'.optional($this->updated_at)->timestamp;
    }
}
