<?php

namespace App\Models\Concerns;

use App\Models\Project;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/** Élément d'un projet : interdit de le créer, le modifier ou le supprimer quand le projet est clos (lecture seule). */
trait BelongsToOpenProject
{
    public static function bootBelongsToOpenProject(): void
    {
        $guard = function ($model) {
            $project = $model->owningProject();
            if ($project && $project->isClosed()) {
                throw ValidationException::withMessages(['project' => __('Ce projet est clos : il est en lecture seule.')]);
            }
        };
        static::saving($guard);
        static::deleting($guard);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function owningProject(): ?Project
    {
        return $this->project_id ? Project::query()->find($this->project_id) : null;
    }
}
