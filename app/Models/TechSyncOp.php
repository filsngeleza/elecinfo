<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Saisie hors ligne déjà traitée (clé = identifiant généré sur l'appareil) : garantit l'absence de doublon. */
class TechSyncOp extends Model
{
    protected $primaryKey = 'uuid';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];
}
