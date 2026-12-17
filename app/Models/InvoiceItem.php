<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class InvoiceItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'discount_pct' => 'decimal:2', 'line_total' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::saving(function (InvoiceItem $i) {
            self::assertDraft($i);
            $i->line_total = round((float) $i->quantity * (float) $i->unit_price * (1 - (float) $i->discount_pct / 100), 2);
        });
        static::deleting(fn (InvoiceItem $i) => self::assertDraft($i));
    }

    private static function assertDraft(InvoiceItem $i): void
    {
        $status = Invoice::query()->whereKey($i->invoice_id)->value('status');
        if ($status !== null && $status !== 'draft') {
            throw ValidationException::withMessages(['items' => 'Les lignes d\'une facture émise ne sont plus modifiables.']);
        }
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
