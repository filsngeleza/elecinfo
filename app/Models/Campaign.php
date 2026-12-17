<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Campagne e-mail ou SMS (M17), envoyée uniquement aux contacts consentants. */
class Campaign extends Model
{
    public const STATUSES = ['draft' => 'Brouillon', 'sending' => 'En cours d\'envoi', 'sent' => 'Envoyée', 'cancelled' => 'Annulée'];

    public const AUDIENCES = ['newsletter' => 'Abonnés à la lettre d\'information (confirmés)', 'clients' => 'Clients ayant accepté les informations commerciales', 'all' => 'Les deux'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['launched_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
