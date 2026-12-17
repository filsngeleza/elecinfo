<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Équipement installé chez un client (M11), rattaché à un client et à un site, identifié par QR code. */
class Equipment extends Model
{
    protected $table = 'equipment';

    public const TYPES = [
        'onduleur' => 'Onduleur',
        'panneaux_solaires' => 'Champ de panneaux solaires',
        'batteries' => 'Parc de batteries',
        'groupe_electrogene' => 'Groupe électrogène',
        'tableau_electrique' => 'Tableau électrique',
        'climatisation' => 'Climatisation',
        'reseau_informatique' => 'Réseau informatique',
        'serveur' => 'Serveur',
        'videosurveillance' => 'Vidéosurveillance',
        'automate' => 'Automate / automatisme',
        'autre' => 'Autre',
    ];

    public const STATUSES = ['in_service' => 'En service', 'down' => 'En panne', 'decommissioned' => 'Hors parc'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'installed_on' => 'date', 'manufacturer_warranty_until' => 'date', 'elecinfo_warranty_until' => 'date',
            'manufacturer_warranty_alerted_on' => 'date', 'elecinfo_warranty_alerted_on' => 'date',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(ClientSite::class, 'client_site_id');
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(MaintenanceContract::class, 'maintenance_contract_id');
    }

    public function failures(): HasMany
    {
        return $this->hasMany(EquipmentFailure::class)->latest('failed_at');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(EquipmentPart::class);
    }

    public function planStates(): HasMany
    {
        return $this->hasMany(EquipmentPlanState::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /** Contrat en vigueur aujourd'hui (actif et dans ses dates). */
    public function activeContract(): ?MaintenanceContract
    {
        $c = $this->contract;

        return $c && $c->isInForce() ? $c : null;
    }

    public function scanUrl(): string
    {
        return route('equipment.scan', ['token' => $this->qr_token]);
    }
}
