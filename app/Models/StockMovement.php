<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/** Mouvement de stock : immuable une fois enregistré (la correction passe par un mouvement inverse). */
class StockMovement extends Model
{
    public const REASONS = [
        'purchase' => 'Réception fournisseur', 'project' => 'Projet', 'ticket' => 'Intervention', 'sale' => 'Vente',
        'transfer' => 'Transfert', 'inventory' => 'Ajustement d\'inventaire', 'return' => 'Retour', 'initial' => 'Stock initial', 'loss' => 'Perte ou casse',
    ];

    /** Motifs admis pour une sortie manuelle (aucune sortie sans motif). */
    public const OUT_REASONS = ['project', 'ticket', 'sale', 'loss', 'return'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2', 'unit_cost' => 'decimal:4', 'avg_cost_after' => 'decimal:4', 'qty_after' => 'decimal:2',
            'serials' => 'array', 'moved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Un mouvement de stock ne se modifie pas.'));
        static::deleting(fn () => throw new LogicException('Un mouvement de stock ne se supprime pas.'));
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sourceLabel(): ?string
    {
        $s = $this->source;

        return match (true) {
            $s instanceof Project => 'Projet '.$s->code,
            $s instanceof Ticket => 'Intervention '.$s->reference,
            $s instanceof PurchaseOrder => 'Bon de commande '.$s->number,
            $s instanceof StockCount => 'Inventaire '.$s->reference,
            $s !== null => class_basename($s).' #'.$s->getKey(),
            default => null,
        };
    }
}
