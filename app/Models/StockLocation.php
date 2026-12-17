<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** Emplacement d'un entrepôt (rayon, étagère, véhicule…). */
class StockLocation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function label(): string
    {
        return $this->warehouse->code.' / '.$this->code.($this->name ? ' — '.$this->name : '');
    }

    /** @return Collection<int, string> */
    public static function options(): Collection
    {
        return static::query()->with('warehouse')->whereHas('warehouse', fn ($q) => $q->where('active', true))->get()
            ->sortBy(fn ($l) => $l->label())->mapWithKeys(fn (StockLocation $l) => [$l->id => $l->label()]);
    }

    public static function default(): ?self
    {
        return static::query()->where('is_default', true)->first() ?? static::query()->orderBy('id')->first();
    }
}
