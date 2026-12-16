<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Quote extends Model
{
    public const STATUSES = [
        'draft' => 'Brouillon',
        'pending_approval' => 'À valider',
        'approved' => 'Validé',
        'sent' => 'Envoyé',
        'accepted' => 'Accepté',
        'refused' => 'Refusé',
        'expired' => 'Expiré',
        'superseded' => 'Remplacé par une version',
        'converted' => 'Transformé',
    ];

    /** Statuts dans lesquels le contenu du devis ne peut plus être modifié : il faut créer une nouvelle version. */
    public const LOCKED = ['sent', 'accepted', 'refused', 'expired', 'superseded', 'converted'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'valid_until' => 'date',
            'approved_at' => 'datetime',
            'sent_at' => 'datetime',
            'responded_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function quoteRequest(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('position')->chaperone();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function convertedTo(): MorphTo
    {
        return $this->morphTo();
    }

    public function versions(): HasMany
    {
        return $this->hasMany(Quote::class, 'group_uuid', 'group_uuid')->orderBy('version');
    }

    public function isLocked(): bool
    {
        return in_array($this->status, self::LOCKED, true);
    }

    public function maxDiscountPct(): float
    {
        return (float) $this->items->max('discount_pct');
    }

    public function displayNumber(): string
    {
        return ($this->number ?? 'BROUILLON-'.$this->id).($this->version > 1 ? ' v'.$this->version : '');
    }
}
