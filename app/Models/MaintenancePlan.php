<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Plan de maintenance préventive par type d'équipement. */
class MaintenancePlan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function states(): HasMany
    {
        return $this->hasMany(EquipmentPlanState::class);
    }
}
