<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectReserve extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['lifted_at' => 'datetime'];
    }

    public function acceptance(): BelongsTo
    {
        return $this->belongsTo(ProjectAcceptance::class, 'project_acceptance_id');
    }

    public function lifter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lifted_by');
    }
}
