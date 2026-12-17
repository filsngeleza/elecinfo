<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOpenProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ProjectTask extends Model
{
    use BelongsToOpenProject;

    public const STATUSES = ['todo' => 'À faire', 'in_progress' => 'En cours', 'blocked' => 'Bloquée', 'done' => 'Terminée'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'late_alerted_on' => 'date', 'planned_hours' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::saving(function (ProjectTask $t) {
            if ($t->status === 'done') {
                $t->progress = 100;
            }
            if ($t->end_date && $t->start_date && $t->end_date->lt($t->start_date)) {
                $t->end_date = $t->start_date->copy();
            }
        });
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(ProjectPhase::class, 'project_phase_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** Tâches amont (dont celle-ci dépend). */
    public function predecessors(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'project_task_dependencies', 'task_id', 'depends_on_id');
    }

    /** Tâches aval (qui dépendent de celle-ci). */
    public function successors(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'project_task_dependencies', 'depends_on_id', 'task_id');
    }

    public function durationDays(): int
    {
        return (int) $this->start_date->diffInDays($this->end_date) + 1;
    }

    public function isLate(): bool
    {
        return $this->status !== 'done' && $this->end_date->lt(today(config('elecinfo.timezone')));
    }
}
