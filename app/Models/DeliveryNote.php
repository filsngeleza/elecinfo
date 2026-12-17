<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Bon de livraison, lié à la commande (devis accepté) et à la facture. */
class DeliveryNote extends Model
{
    public const STATUSES = ['draft' => 'Brouillon', 'issued' => 'Émis', 'delivered' => 'Livré'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['delivered_on' => 'date'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryNoteItem::class)->orderBy('position')->chaperone();
    }

    public function displayNumber(): string
    {
        return $this->number ?? 'BROUILLON-'.$this->id;
    }
}
