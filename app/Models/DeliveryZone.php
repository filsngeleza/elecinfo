<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Zone de livraison à Kinshasa (communes desservies, tarif, délai). */
class DeliveryZone extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['communes' => 'array', 'fee' => 'decimal:2', 'active' => 'boolean'];
    }
}
