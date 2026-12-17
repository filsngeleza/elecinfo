<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dépense de l'entreprise. Une dépense sans justificatif est signalée. */
class Expense extends Model
{
    public const CATEGORIES = [
        'achat_materiel' => 'Achat de matériel',
        'sous_traitance' => 'Sous-traitance',
        'transport' => 'Transport et carburant',
        'salaires' => 'Salaires et primes',
        'loyer' => 'Loyer et charges',
        'telecom' => 'Téléphone et internet',
        'outillage' => 'Outillage',
        'impots' => 'Impôts et taxes',
        'autre' => 'Autre',
    ];

    /** Correspondance vers la nature de coût d'un projet (M05). */
    public const PROJECT_NATURE = [
        'achat_materiel' => 'materiel', 'sous_traitance' => 'sous_traitance', 'transport' => 'transport',
        'salaires' => 'main_oeuvre', 'outillage' => 'materiel',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['spent_on' => 'date', 'amount' => 'decimal:2', 'exchange_rate' => 'decimal:4'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function hasReceipt(): bool
    {
        return $this->document_id !== null;
    }

    public function scopeWithoutReceipt(Builder $query): Builder
    {
        return $query->whereNull('document_id');
    }
}
