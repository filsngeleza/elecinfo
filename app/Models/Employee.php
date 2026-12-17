<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Dossier employé (M14) : données strictement nécessaires, accès RH et direction. */
class Employee extends Model
{
    public const CONTRACTS = ['cdi' => 'CDI', 'cdd' => 'CDD', 'stage' => 'Stage', 'prestataire' => 'Prestataire'];

    public const SKILL_LEVELS = [1 => 'Notions', 2 => 'Autonome', 3 => 'Confirmé', 4 => 'Expert'];

    protected $guarded = ['id'];

    protected $attributes = ['active' => true];

    protected static function booted(): void
    {
        static::creating(function (Employee $e) {
            $e->number ??= Sequence::next('employee', 'EMP');
        });
    }

    protected function casts(): array
    {
        return ['hired_on' => 'date', 'left_on' => 'date', 'specialties' => 'array', 'active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class)->withPivot('level');
    }

    public function certifications(): HasMany
    {
        return $this->hasMany(EmployeeCertification::class)->where('kind', 'certification');
    }

    public function clearances(): HasMany
    {
        return $this->hasMany(EmployeeCertification::class)->where('kind', 'habilitation');
    }

    public function credentials(): HasMany
    {
        return $this->hasMany(EmployeeCertification::class);
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class);
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function trainings(): HasMany
    {
        return $this->hasMany(Training::class);
    }

    public function workLogs(): HasMany
    {
        return $this->hasMany(WorkLog::class);
    }
}
