<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Article de stock (M07). Disponible = stock physique − réservations actives. */
class StockItem extends Model
{
    public const CATEGORIES = [
        'solaire' => 'Solaire', 'electricite' => 'Électricité', 'informatique' => 'Informatique', 'electronique' => 'Électronique',
        'securite' => 'Sécurité', 'automatisation' => 'Automatisation', 'consommable' => 'Consommable', 'outillage' => 'Outillage',
    ];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (StockItem $item) {
            $item->qr_token ??= Str::random(32);
        });
    }

    protected function casts(): array
    {
        return [
            'serial_tracked' => 'boolean', 'active' => 'boolean', 'min_qty' => 'decimal:2', 'reorder_qty' => 'decimal:2',
            'avg_cost' => 'decimal:4', 'low_stock_alerted_on' => 'date',
        ];
    }

    public function levels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('moved_at')->latest('id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    public function serials(): HasMany
    {
        return $this->hasMany(StockSerial::class);
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class)->withPivot(['id', 'supplier_ref', 'unit_price', 'currency', 'lead_time_days', 'preferred'])->withTimestamps();
    }

    public function priceItem(): BelongsTo
    {
        return $this->belongsTo(PriceItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function physical(?int $locationId = null): float
    {
        $q = StockLevel::query()->where('stock_item_id', $this->id);
        if ($locationId) {
            $q->where('stock_location_id', $locationId);
        }

        return (float) $q->sum('quantity');
    }

    public function reserved(): float
    {
        return (float) StockReservation::query()->where('stock_item_id', $this->id)->where('status', 'active')
            ->selectRaw('COALESCE(SUM(quantity - consumed), 0) AS r')->value('r');
    }

    public function available(): float
    {
        return round($this->physical() - $this->reserved(), 2);
    }

    public function isLow(): bool
    {
        return (float) $this->min_qty > 0 && $this->available() <= (float) $this->min_qty;
    }

    public function preferredSupplier(): ?Supplier
    {
        return $this->suppliers()->orderByDesc('stock_item_supplier.preferred')->orderBy('stock_item_supplier.unit_price')->first();
    }

    public function scanUrl(): string
    {
        return route('stock.scan', $this->qr_token);
    }
}
