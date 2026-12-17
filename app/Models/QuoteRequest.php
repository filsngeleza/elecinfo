<?php

namespace App\Models;

use App\Ai\RequestClassifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class QuoteRequest extends Model
{
    public const STATUSES = ['new' => 'Nouvelle', 'qualified' => 'Qualifiée', 'visit_scheduled' => 'Visite planifiée', 'quoted' => 'Devis émis', 'won' => 'Acceptée', 'lost' => 'Perdue', 'cancelled' => 'Annulée'];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::created(fn (QuoteRequest $r) => app(RequestClassifier::class)->suggestFor($r)); // qualification suggérée (M19)
    }

    public function aiSuggestions(): MorphMany
    {
        return $this->morphMany(AiSuggestion::class, 'subject');
    }

    protected function casts(): array
    {
        return ['answers' => 'array', 'preferred_visit_date' => 'date', 'visit_at' => 'datetime', 'visit_confirmed_at' => 'datetime'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function visitTechnician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'visit_technician_id');
    }

    public function simulation(): BelongsTo
    {
        return $this->belongsTo(SolarSimulation::class, 'simulation_id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function domainLabel(): string
    {
        return config('elecinfo.domains.'.$this->domain.'.fr') ?? $this->domain;
    }
}
