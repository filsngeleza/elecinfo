<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EquipmentPlanState extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['next_due_on' => 'date', 'last_done_on' => 'date', 'overdue_alerted_on' => 'date'];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MaintenancePlan::class, 'maintenance_plan_id');
    }
}
