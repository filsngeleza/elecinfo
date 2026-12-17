<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Certification ou habilitation électrique d'un employé (M14), avec date d'expiration.
 * Une alerte part 60 jours avant l'expiration ; une habilitation expirée bloque l'affectation aux missions qui l'exigent.
 */
class EmployeeCertification extends Model
{
    public const ALERT_DAYS = 60;

    /** Habilitations électriques (NF C 18-510) : basse tension (B) et haute tension (H). */
    public const CLEARANCES = [
        'B0' => 'B0 : non électricien, BT', 'H0' => 'H0 : non électricien, HT', 'B1' => 'B1 : exécutant BT', 'B1V' => 'B1V : exécutant BT, voisinage',
        'B2' => 'B2 : chargé de travaux BT', 'B2V' => 'B2V : chargé de travaux BT, voisinage', 'BR' => 'BR : intervention BT générale',
        'BC' => 'BC : consignation BT', 'BE' => 'BE : opérations spécifiques BT', 'BP' => 'BP : photovoltaïque', 'H1' => 'H1 : exécutant HT',
        'H1V' => 'H1V : exécutant HT, voisinage', 'H2' => 'H2 : chargé de travaux HT', 'H2V' => 'H2V : chargé de travaux HT, voisinage', 'HC' => 'HC : consignation HT',
    ];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updated(function (EmployeeCertification $c) {
            if ($c->wasChanged('expires_on')) {
                static::query()->whereKey($c->id)->update(['alerted_on' => null]); // nouvelle date : nouvelle alerte
                $c->alerted_on = null;
            }
        });
    }

    protected function casts(): array
    {
        return ['obtained_on' => 'date', 'expires_on' => 'date', 'alerted_on' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function label(): string
    {
        return $this->kind === 'habilitation' ? (self::CLEARANCES[$this->name] ?? $this->name) : $this->name;
    }

    public function isValidOn(\DateTimeInterface $date): bool
    {
        return $this->expires_on === null || $this->expires_on->gte(Carbon::instance($date)->startOfDay());
    }
}
