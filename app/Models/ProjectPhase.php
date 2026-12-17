<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOpenProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Lot du WBS (arborescence de livrables). */
class ProjectPhase extends Model
{
    use BelongsToOpenProject;

    protected $guarded = ['id'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class);
    }

    /** Numérotation WBS : 1, 1.2, 1.2.3… */
    public function wbsCode(): string
    {
        $siblings = self::query()->where('project_id', $this->project_id)->where('parent_id', $this->parent_id)->orderBy('position')->orderBy('id')->pluck('id')->all();
        $n = array_search($this->id, $siblings, true) + 1;

        return $this->parent ? $this->parent->wbsCode().'.'.$n : (string) $n;
    }
}
