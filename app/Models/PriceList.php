<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Grille de prix professionnelle, pour un client précis ou pour un segment de clients. */
class PriceList extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['discount_pct' => 'decimal:2', 'active' => 'boolean'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }
}
