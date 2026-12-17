<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * Facture (M08). Une facture émise n'est plus modifiable : seuls les champs de suivi (paiements, avoirs, statut)
 * évoluent. Une erreur se corrige par un avoir.
 */
class Invoice extends Model
{
    public const TYPES = [
        'proforma' => 'Pro forma',
        'deposit' => 'Facture d\'acompte',
        'final' => 'Facture définitive',
        'credit_note' => 'Avoir',
    ];

    public const STATUSES = [
        'draft' => 'Brouillon',
        'issued' => 'Émise',
        'partially_paid' => 'Partiellement payée',
        'paid' => 'Payée',
        'cancelled' => 'Annulée',
    ];

    /** Types qui comptent dans le chiffre d'affaires (une pro forma n'y entre jamais). */
    public const REVENUE_TYPES = ['deposit', 'final'];

    /** Champs qui peuvent encore changer après l'émission. */
    public const TRACKING_FIELDS = ['status', 'paid_total', 'credited_total', 'balance', 'updated_at'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
            'due_on' => 'date',
            'issued_at' => 'datetime',
            'exchange_rate' => 'decimal:4',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'deposits_deducted' => 'decimal:2',
            'paid_total' => 'decimal:2',
            'credited_total' => 'decimal:2',
            'balance' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Invoice $invoice) {
            if ($invoice->getOriginal('status') === 'draft') {
                return;
            }
            $changed = array_diff(array_keys($invoice->getDirty()), self::TRACKING_FIELDS);
            if ($changed !== []) {
                throw ValidationException::withMessages(['invoice' => 'Une facture émise n\'est plus modifiable. Corrigez-la par un avoir.']);
            }
        });
        static::deleting(function (Invoice $invoice) {
            if ($invoice->status !== 'draft') {
                throw ValidationException::withMessages(['invoice' => 'Une facture émise ne peut pas être supprimée.']);
            }
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Pour un avoir : la facture corrigée. */
    public function original(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(Invoice::class, 'invoice_id')->where('type', 'credit_note');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('position')->chaperone();
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(PaymentSchedule::class)->orderBy('due_on')->orderBy('position');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function depositDeductions(): HasMany
    {
        return $this->hasMany(InvoiceDepositDeduction::class);
    }

    public function deliveryNotes(): HasMany
    {
        return $this->hasMany(DeliveryNote::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isCreditNote(): bool
    {
        return $this->type === 'credit_note';
    }

    /** Montant net à encaisser : total moins les acomptes déduits. */
    public function amountDue(): float
    {
        return round((float) $this->total - (float) $this->deposits_deducted, 2);
    }

    public function displayNumber(): string
    {
        return $this->number ?? 'BROUILLON-'.$this->id;
    }

    /** Factures qui portent une créance client (hors pro forma et avoirs). */
    public function scopeReceivable(Builder $query): Builder
    {
        return $query->whereIn('type', self::REVENUE_TYPES)->whereIn('status', ['issued', 'partially_paid']);
    }
}
