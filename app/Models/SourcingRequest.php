<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Consultation de fournisseurs pour un même besoin (M15) : les offres sont comparées puis une est retenue. */
class SourcingRequest extends Model
{
    public const STATUSES = ['open' => 'En cours', 'decided' => 'Offre retenue', 'cancelled' => 'Abandonnée'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function offers(): HasMany
    {
        return $this->hasMany(SourcingOffer::class);
    }

    public function selectedOffer(): BelongsTo
    {
        return $this->belongsTo(SourcingOffer::class, 'selected_offer_id');
    }

    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
