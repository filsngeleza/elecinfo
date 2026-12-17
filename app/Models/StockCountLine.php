<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCountLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expected_qty' => 'decimal:2', 'counted_qty' => 'decimal:2'];
    }

    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(StockCount::class, 'stock_count_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    public function gap(): ?float
    {
        return $this->counted_qty === null ? null : round((float) $this->counted_qty - (float) $this->expected_qty, 2);
    }
}
