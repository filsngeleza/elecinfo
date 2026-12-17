<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Incident remonté du terrain (sécurité ou matériel). */
class Incident extends Model
{
    public const TYPES = ['safety' => 'Sécurité', 'equipment' => 'Matériel'];

    public const SEVERITIES = ['low' => 'Faible', 'medium' => 'Moyenne', 'high' => 'Grave'];

    public const STATUSES = ['open' => 'Ouvert', 'in_progress' => 'En traitement', 'closed' => 'Clos'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
