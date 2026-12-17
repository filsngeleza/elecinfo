<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Matériel réservé pour un projet, une intervention ou une commande : il n'est plus disponible à la vente. */
class StockReservation extends Model
{
    public const STATUSES = ['active' => 'Active', 'consumed' => 'Consommée', 'released' => 'Libérée'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'consumed' => 'decimal:2'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    public function reservable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function remaining(): float
    {
        return round((float) $this->quantity - (float) $this->consumed, 2);
    }

    public function reservableLabel(): string
    {
        $r = $this->reservable;

        return match (true) {
            $r instanceof Project => 'Projet '.$r->code,
            $r instanceof Ticket => 'Intervention '.$r->reference,
            $r !== null => class_basename($r).' #'.$r->getKey(),
            default => '—',
        };
    }
}
