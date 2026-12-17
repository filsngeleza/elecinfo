<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Bon de commande fournisseur, numéroté BC-AAAA-NNNN à l'émission. */
class PurchaseOrder extends Model
{
    public const STATUSES = ['draft' => 'Brouillon', 'issued' => 'Émis', 'partially_received' => 'Reçu partiellement', 'received' => 'Reçu', 'cancelled' => 'Annulé'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['expected_on' => 'date', 'issued_at' => 'datetime', 'received_at' => 'datetime', 'total' => 'decimal:2', 'exchange_rate' => 'decimal:4'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('position');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    public function rating(): HasOne
    {
        return $this->hasOne(SupplierRating::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class, 'purchase_request_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['issued', 'partially_received'], true);
    }

    public function label(): string
    {
        return $this->number ?? ('Brouillon #'.$this->id);
    }
}
