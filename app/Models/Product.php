<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedSlug;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\Publishable;
use App\Services\ShopSearch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasLocalizedSlug, HasTranslations, Publishable;

    protected array $translatable = ['slug', 'name', 'description', 'specs', 'seo_title', 'seo_description'];

    protected $guarded = ['id'];

    /** Caractéristiques structurées, filtrables et comparables (clé => [libellé fr, libellé en, unité]). */
    public const FEATURES = [
        'power_w' => ['Puissance', 'Power', 'W'],
        'voltage_v' => ['Tension', 'Voltage', 'V'],
        'capacity_ah' => ['Capacité', 'Capacity', 'Ah'],
        'energy_wh' => ['Énergie', 'Energy', 'Wh'],
        'current_a' => ['Courant', 'Current', 'A'],
        'warranty_months' => ['Garantie', 'Warranty', 'mois'],
    ];

    protected static function booted(): void
    {
        static::saving(function (Product $p) {
            $p->search_index = app(ShopSearch::class)->indexFor($p);
            if ($p->orderable && (! $p->price || ($p->currency ?? 'USD') !== 'USD' || ! $p->show_price)) {
                $p->orderable = false; // commande en ligne : prix affiché, en USD
            }
        });
    }

    protected function casts(): array
    {
        return [
            'show_price' => 'boolean', 'is_demo' => 'boolean', 'price' => 'decimal:2', 'features' => 'array', 'orderable' => 'boolean',
            'promo_price' => 'decimal:2', 'promo_starts_at' => 'datetime', 'promo_ends_at' => 'datetime',
        ];
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ShopCategory::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(ProductFile::class)->orderBy('position');
    }

    public function stockItems(): HasMany
    {
        return $this->hasMany(StockItem::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    /** Promotion en cours : appliquée et arrêtée automatiquement aux dates prévues (évaluée à la requête). */
    public function promoActive(): bool
    {
        $now = now();

        return $this->promo_price !== null && (float) $this->promo_price > 0 && (! $this->price || (float) $this->promo_price < (float) $this->price)
            && (! $this->promo_starts_at || $this->promo_starts_at->lte($now)) && (! $this->promo_ends_at || $this->promo_ends_at->gt($now));
    }

    public function feature(string $key): ?float
    {
        $v = ($this->features ?? [])[$key] ?? null;

        return $v === null || $v === '' ? null : (float) $v;
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_id');
    }
}
