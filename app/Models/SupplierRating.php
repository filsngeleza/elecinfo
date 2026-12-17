<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Évaluation d'un fournisseur (qualité, délai, prix, de 1 à 5), au plus une par commande. */
class SupplierRating extends Model
{
    protected $guarded = ['id'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function overall(): float
    {
        return round(($this->quality + $this->delay + $this->price) / 3, 2);
    }
}
