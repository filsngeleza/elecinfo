<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Fournisseur (M07) : contacts, contrats, documents administratifs, évaluations et consultations (M15). */
class Supplier extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['categories' => 'array', 'active' => 'boolean'];
    }

    public function items(): BelongsToMany
    {
        return $this->belongsToMany(StockItem::class)->withPivot(['supplier_ref', 'unit_price', 'currency', 'lead_time_days', 'preferred'])->withTimestamps();
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(SupplierContact::class)->orderByDesc('is_primary');
    }

    public function contracts(): MorphMany
    {
        return $this->morphMany(ThirdPartyContract::class, 'contractable');
    }

    public function adminDocuments(): HasMany
    {
        return $this->hasMany(SupplierDocument::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(SupplierRating::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /** Recherche par nom ou par catégorie de produits. */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%'.mb_strtolower($term).'%';

        return $query->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(categories) LIKE ?', [$like]));
    }
}
