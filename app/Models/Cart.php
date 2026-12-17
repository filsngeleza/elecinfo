<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Panier : rattaché au compte (conservé 30 jours) ou à la session d'un visiteur. */
class Cart extends Model
{
    public const KEEP_DAYS = 30;

    protected $guarded = ['id'];

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }
}
