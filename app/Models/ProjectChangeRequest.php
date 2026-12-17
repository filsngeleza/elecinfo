<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOpenProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectChangeRequest extends Model
{
    use BelongsToOpenProject;

    public const STATUSES = ['proposed' => 'Proposée', 'approved' => 'Validée', 'rejected' => 'Refusée'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['cost_impact' => 'decimal:2', 'price_impact' => 'decimal:2', 'delay_days' => 'integer', 'decided_at' => 'datetime'];
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(ProjectPhase::class, 'project_phase_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
