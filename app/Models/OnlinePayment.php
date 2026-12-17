<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Transaction de paiement en ligne chez un prestataire (M09). Aucune donnée de carte n'est conservée. */
class OnlinePayment extends Model
{
    public const STATUSES = [
        'pending' => 'En attente',
        'succeeded' => 'Réussi',
        'failed' => 'Échoué',
        'partially_refunded' => 'Partiellement remboursé',
        'refunded' => 'Remboursé',
    ];

    public const METHODS = ['mobile_money' => 'Mobile money', 'card' => 'Carte Visa / Mastercard'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'refunded_amount' => 'decimal:2', 'completed_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(OnlineRefund::class);
    }

    public function webhookEvents(): HasMany
    {
        return $this->hasMany(PaymentWebhookEvent::class);
    }

    public function refundable(): float
    {
        return in_array($this->status, ['succeeded', 'partially_refunded'], true) ? round((float) $this->amount - (float) $this->refunded_amount, 2) : 0.0;
    }

    /** Numéro masqué pour l'affichage (les 3 derniers chiffres seulement). */
    public function maskedPhone(): ?string
    {
        return $this->phone ? str_repeat('•', max(0, strlen($this->phone) - 3)).substr($this->phone, -3) : null;
    }
}
