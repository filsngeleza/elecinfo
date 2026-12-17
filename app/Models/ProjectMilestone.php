<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOpenProject;
use Illuminate\Database\Eloquent\Model;

class ProjectMilestone extends Model
{
    use BelongsToOpenProject;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'reached_at' => 'datetime', 'late_alerted_on' => 'date'];
    }

    /** Jalon dépassé et non atteint : en alerte. */
    public function isOverdue(): bool
    {
        return $this->reached_at === null && $this->due_date->lt(today(config('elecinfo.timezone')));
    }
}
