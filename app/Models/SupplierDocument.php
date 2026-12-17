<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Document administratif d'un fournisseur, avec date d'expiration (M15). */
class SupplierDocument extends Model
{
    public const TYPES = [
        'rccm' => 'RCCM', 'id_nat' => 'Identification nationale', 'nif' => 'Numéro d\'impôt', 'attestation_fiscale' => 'Attestation fiscale',
        'attestation_cnss' => 'Attestation CNSS', 'assurance' => 'Attestation d\'assurance', 'agrement' => 'Agrément / licence', 'autre' => 'Autre',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'expires_on' => 'date', 'alerted_on' => 'date'];
    }

    protected static function booted(): void
    {
        static::saving(function (SupplierDocument $d) {
            if ($d->exists && $d->isDirty('expires_on')) {
                $d->alerted_on = null;
            }
        });
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->lt(today(config('elecinfo.timezone')));
    }

    public function scopeExpired(Builder $q): Builder
    {
        return $q->whereNotNull('expires_on')->whereDate('expires_on', '<', today(config('elecinfo.timezone')));
    }
}
