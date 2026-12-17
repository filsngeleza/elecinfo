<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Code de réduction : pourcentage ou montant, plafond, période de validité, nombre d'utilisations. */
class DiscountCode extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'max_discount' => 'decimal:2', 'min_order' => 'decimal:2', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(fn (DiscountCode $c) => $c->code = mb_strtoupper(trim($c->code)));
    }
}
