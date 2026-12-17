<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Contrat de maintenance : périmètre, fréquence des visites, engagements de service (SLA), prix. */
class MaintenanceContract extends Model
{
    public const FREQUENCIES = ['monthly' => 'Mensuelle', 'quarterly' => 'Trimestrielle', 'semiannual' => 'Semestrielle', 'annual' => 'Annuelle'];

    public const BILLING = ['monthly' => 'Mensuelle', 'quarterly' => 'Trimestrielle', 'annual' => 'Annuelle'];

    public const STATUSES = ['active' => 'Actif', 'suspended' => 'Suspendu', 'ended' => 'Terminé'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'price' => 'decimal:2'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function equipment(): HasMany
    {
        return $this->hasMany(Equipment::class);
    }

    public function isInForce(?\DateTimeInterface $at = null): bool
    {
        $d = Carbon::instance($at ?? now(config('elecinfo.timezone')))->toDateString();

        return $this->status === 'active' && $this->starts_on->toDateString() <= $d && (! $this->ends_on || $this->ends_on->toDateString() >= $d);
    }

    public function slaSummary(): string
    {
        return 'Arrivée sous '.$this->response_hours.' h'.($this->resolution_hours ? ', remise en service sous '.$this->resolution_hours.' h' : '');
    }
}
