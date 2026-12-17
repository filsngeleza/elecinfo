<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Suggestion de qualification automatique d'une demande (M19) et sa validation par un humain. */
class AiSuggestion extends Model
{
    public const FIELDS = ['domain' => 'Domaine', 'priority' => 'Priorité', 'type' => 'Type'];

    public const STATUSES = ['pending' => 'À valider', 'accepted' => 'Confirmée', 'corrected' => 'Corrigée'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'pending', 'confidence' => 0];

    protected function casts(): array
    {
        return ['matched' => 'array', 'confidence' => 'float', 'reviewed_at' => 'datetime'];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function label(?string $value): string
    {
        return match ($this->field) {
            'domain' => $value ? domain_label($value) : '—',
            'priority' => Ticket::PRIORITIES[$value] ?? ($value ?? '—'),
            'type' => Ticket::TYPES[$value] ?? ($value ?? '—'),
            default => (string) $value,
        };
    }
}
