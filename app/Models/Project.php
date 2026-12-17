<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Validation\ValidationException;

/** Projet (M05). Un projet clos est en lecture seule et son bilan financier est figé. */
class Project extends Model
{
    public const TYPES = ['informatique' => 'Informatique', 'electrique' => 'Électrique', 'electronique' => 'Électronique', 'photovoltaique' => 'Photovoltaïque'];

    public const STATUSES = ['draft' => 'En préparation', 'active' => 'En cours', 'on_hold' => 'Suspendu', 'accepted' => 'Réceptionné', 'closed' => 'Clos'];

    /** Phases standard appliquées à la création, par type de projet. */
    public const PHASE_TEMPLATES = [
        'informatique' => ['Étude et conception', 'Approvisionnement', 'Installation et câblage', 'Configuration et mise en service', 'Formation et réception'],
        'electrique' => ['Étude et plans', 'Approvisionnement', 'Installation', 'Essais et mise en service', 'Réception'],
        'electronique' => ['Étude et conception', 'Approvisionnement', 'Fabrication et intégration', 'Tests et mise en service', 'Réception'],
        'photovoltaique' => ['Étude et dimensionnement', 'Approvisionnement', 'Installation', 'Mise en service', 'Réception'],
    ];

    public const NATURES = ['materiel' => 'Matériel', 'main_oeuvre' => 'Main-d\'œuvre', 'sous_traitance' => 'Sous-traitance', 'transport' => 'Transport', 'autre' => 'Autre'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date', 'end_date' => 'date', 'baseline_end_date' => 'date', 'next_report_on' => 'date',
            'budget_frozen_at' => 'datetime', 'closed_at' => 'datetime', 'final_figures' => 'array', 'contract_amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Project $p) {
            if ($p->getOriginal('status') === 'closed') {
                throw ValidationException::withMessages(['project' => __('Ce projet est clos : il est en lecture seule.')]);
            }
        });
        static::deleting(function (Project $p) {
            if ($p->status !== 'draft') {
                throw ValidationException::withMessages(['project' => __('Seul un projet en préparation peut être supprimé.')]);
            }
        });
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public function isBudgetFrozen(): bool
    {
        return $this->budget_frozen_at !== null;
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(ClientSite::class, 'client_site_id');
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function phases(): HasMany
    {
        return $this->hasMany(ProjectPhase::class)->orderBy('position');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class)->orderBy('start_date')->orderBy('position');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class)->orderBy('due_date');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    public function toolBookings(): HasMany
    {
        return $this->hasMany(ProjectToolBooking::class);
    }

    public function budgetLines(): HasMany
    {
        return $this->hasMany(ProjectBudgetLine::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(ProjectExpense::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function risks(): HasMany
    {
        return $this->hasMany(ProjectRisk::class);
    }

    public function changeRequests(): HasMany
    {
        return $this->hasMany(ProjectChangeRequest::class);
    }

    public function acceptances(): HasMany
    {
        return $this->hasMany(ProjectAcceptance::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ProjectReport::class)->latest('period_end');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /** Membre du projet (chef de projet ou personne affectée) : utilisé pour l'accès aux documents du projet. */
    public function hasMember(User $user): bool
    {
        return $this->manager_id === $user->id || $this->members()->where('user_id', $user->id)->exists();
    }

    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if ($user->can('projects.view_all')) {
            return $q;
        }

        return $q->where(fn ($w) => $w->where('manager_id', $user->id)->orWhereHas('members', fn ($m) => $m->where('user_id', $user->id)));
    }
}
