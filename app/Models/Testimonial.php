<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Testimonial extends Model
{
    use HasTranslations;

    protected array $translatable = ['quote'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'is_visible' => 'boolean'];
    }

    /** Règle M01 : témoignage lié à un client réel du CRM et validé par un administrateur. */
    public function scopeDisplayable(Builder $q): Builder
    {
        return $q->where('is_visible', true)->whereNotNull('approved_at')->whereNotNull('approved_by')
            ->whereHas('client');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
