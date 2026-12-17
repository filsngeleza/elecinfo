<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Commande de la boutique (M06). */
class ShopOrder extends Model
{
    public const STATUSES = [
        'pending_approval' => 'En attente de validation interne', 'awaiting_payment' => 'En attente de paiement', 'paid' => 'Payée',
        'preparing' => 'En préparation', 'shipped' => 'En cours de livraison', 'ready' => 'Prête au retrait', 'delivered' => 'Livrée', 'cancelled' => 'Annulée',
    ];

    /** Transitions manuelles autorisées dans le back-office (le paiement est constaté automatiquement par la facture). */
    public const TRANSITIONS = [
        'pending_approval' => ['cancelled'],
        'awaiting_payment' => ['cancelled'],
        'paid' => ['preparing', 'cancelled'],
        'preparing' => ['shipped', 'ready'],
        'shipped' => ['delivered'],
        'ready' => ['delivered'],
        'delivered' => [],
        'cancelled' => [],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'delivery_fee' => 'decimal:2', 'tax' => 'decimal:2', 'total' => 'decimal:2',
            'approved_at' => 'datetime', 'paid_at' => 'datetime', 'delivered_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ShopOrderItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ShopOrderEvent::class)->oldest('id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'delivery_zone_id');
    }

    public function discountCode(): BelongsTo
    {
        return $this->belongsTo(DiscountCode::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(ReturnRequest::class);
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }
}
