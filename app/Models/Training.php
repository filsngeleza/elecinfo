<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Formation suivie ou prévue (M14). */
class Training extends Model
{
    public const STATUSES = ['planned' => 'Prévue', 'completed' => 'Suivie', 'cancelled' => 'Annulée'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'planned'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'hours' => 'decimal:1'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function certification(): BelongsTo
    {
        return $this->belongsTo(EmployeeCertification::class, 'certification_id');
    }
}
