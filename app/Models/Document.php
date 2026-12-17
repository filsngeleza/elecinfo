<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Document extends Model
{
    public const CATEGORIES = [
        'fiche_technique' => 'Fiche technique',
        'plan_electrique' => 'Plan électrique',
        'schema' => 'Schéma technique',
        'contrat' => 'Contrat',
        'rapport' => 'Rapport',
        'certificat' => 'Certificat (garantie, conformité)',
        'pv' => 'Procès-verbal',
        'administratif' => 'Document administratif',
        'justificatif' => 'Justificatif de dépense',
        'autre' => 'Autre',
    ];

    /** Catégories réservées à une permission particulière, en plus de documents.view. */
    public const RESTRICTED = [
        'contrat' => 'documents.contracts',
        'administratif' => 'documents.admin',
        'justificatif' => 'finance.view',
    ];

    /** Catégories toujours journalisées à la consultation. */
    public const SENSITIVE = ['contrat', 'administratif', 'justificatif'];

    /** Catégories qu'un technicien peut consulter quand il est affecté au site, au projet ou à l'intervention. */
    public const TECHNICAL = ['fiche_technique', 'plan_electrique', 'schema', 'rapport', 'pv', 'certificat'];

    /** Catégories qui peuvent être partagées avec le client bénéficiaire. */
    public const CLIENT_SHAREABLE = ['certificat', 'rapport', 'pv', 'plan_electrique', 'schema', 'fiche_technique'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tags' => 'array', 'visible_to_client' => 'boolean', 'locked_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (Document $d) {
            $d->tags = collect($d->tags ?? [])->map(fn ($t) => trim((string) $t))->filter()->unique()->values()->all();
            $d->tags_index = mb_substr(mb_strtolower(implode(' ', $d->tags)), 0, 500) ?: null;
            if ($d->visible_to_client && ! in_array($d->category, self::CLIENT_SHAREABLE, true)) {
                $d->visible_to_client = false;
            }
        });
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(DocumentFolder::class, 'document_folder_id');
    }

    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version');
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class)->ofMany('version', 'max');
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function isSensitive(): bool
    {
        return in_array($this->category, self::SENSITIVE, true) || (bool) $this->folder?->isSensitive();
    }

    /** Recherche sur le titre et les étiquettes (insensible à la casse). */
    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($term)).'%';

        return $q->where(fn (Builder $w) => $w->whereRaw('LOWER(title) LIKE ?', [$like])->orWhere('tags_index', 'like', $like));
    }
}
