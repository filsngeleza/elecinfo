<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Référentiel de compétences (M14). */
class Skill extends Model
{
    protected $guarded = ['id'];

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class)->withPivot('level');
    }
}
