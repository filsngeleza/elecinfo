<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Ticket extends Model
{
    public const TYPES = ['installation' => 'Installation', 'preventive' => 'Maintenance préventive', 'corrective' => 'Maintenance corrective', 'depannage' => 'Dépannage'];

    public const PRIORITIES = ['urgent' => 'Urgente', 'high' => 'Haute', 'normal' => 'Normale', 'low' => 'Basse'];

    /** Délai cible de prise en charge par priorité, en heures (à ajuster selon les contrats SLA). */
    public const TARGET_HOURS = ['urgent' => 4, 'high' => 24, 'normal' => 72, 'low' => 168];

    public const STATUSES = ['new' => 'Nouveau', 'planned' => 'Planifié', 'en_route' => 'En route', 'in_progress' => 'En cours', 'on_hold' => 'En attente', 'resolved' => 'Résolu', 'closed' => 'Clôturé', 'cancelled' => 'Annulé'];

    /** Transitions autorisées du cycle de vie d'une intervention (M04). */
    public const TRANSITIONS = [
        'new' => ['planned', 'in_progress', 'cancelled'],
        'planned' => ['en_route', 'in_progress', 'on_hold', 'cancelled', 'planned'],
        'en_route' => ['in_progress', 'on_hold'],
        'in_progress' => ['on_hold', 'resolved'],
        'on_hold' => ['planned', 'in_progress', 'cancelled'],
        'resolved' => ['closed', 'in_progress'],
        'closed' => [],
        'cancelled' => [],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'due_at' => 'datetime', 'resolved_at' => 'datetime', 'closed_at' => 'datetime', 'signed_at' => 'datetime'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(ClientSite::class, 'client_site_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function technicians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ticket_user');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class)->orderByDesc('id');
    }

    public function project(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function timeEntries(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TicketTimeEntry::class);
    }

    public function usedMaterials(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TicketMaterial::class);
    }

    public function incidents(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Incident::class);
    }

    /** Une intervention signée par le client ne peut plus être modifiée par le technicien. */
    public function isSigned(): bool
    {
        return $this->signed_at !== null;
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function isOverdue(): bool
    {
        return $this->due_at && $this->due_at->isPast() && ! in_array($this->status, ['resolved', 'closed', 'cancelled'], true);
    }
}
