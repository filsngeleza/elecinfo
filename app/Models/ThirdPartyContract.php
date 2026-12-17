<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/** Contrat avec un fournisseur ou un partenaire (M15). L'échéance d'alerte tient compte du préavis. */
class ThirdPartyContract extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'alerted_on' => 'date', 'auto_renew' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (ThirdPartyContract $c) {
            if ($c->exists && $c->isDirty(['ends_on', 'notice_days', 'alert_days'])) {
                $c->alerted_on = null; // nouvelle échéance : nouvelle alerte
            }
        });
    }

    public function contractable(): MorphTo
    {
        return $this->morphTo();
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** Dernier jour pour agir (résilier ou renégocier) = fin − préavis. */
    public function decisionDate(): ?Carbon
    {
        return $this->ends_on?->copy()->subDays($this->notice_days);
    }

    public function alertDate(): ?Carbon
    {
        return $this->decisionDate()?->copy()->subDays($this->alert_days);
    }

    public function status(): string
    {
        $today = today(config('elecinfo.timezone'));

        return match (true) {
            $this->starts_on->gt($today) => 'À venir',
            $this->ends_on && $this->ends_on->lt($today) => 'Échu',
            $this->alertDate() && $this->alertDate()->lte($today) => 'Échéance proche',
            default => 'En cours',
        };
    }
}
