<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Panne d'un équipement : de la panne signalée à la remise en service (base des MTBF, MTTR et disponibilité). */
class EquipmentFailure extends Model
{
    public const CAUSES = [
        'electrique' => 'Défaut électrique',
        'surtension' => 'Surtension / foudre',
        'usure' => 'Usure normale',
        'mauvaise_utilisation' => 'Mauvaise utilisation',
        'environnement' => 'Environnement (chaleur, poussière, humidité)',
        'logiciel' => 'Logiciel / configuration',
        'autre' => 'Autre',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['failed_at' => 'datetime', 'restored_at' => 'datetime'];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
