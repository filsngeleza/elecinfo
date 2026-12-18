<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedSlug;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\Publishable;
use App\Models\Concerns\SharesOnSocialNetworks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class CaseStudy extends Model
{
    use HasLocalizedSlug, HasTranslations, Publishable, SharesOnSocialNetworks;

    protected array $translatable = ['slug', 'title', 'summary', 'context', 'solution', 'results', 'seo_title', 'seo_description'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_demo' => 'boolean', 'client_consent' => 'boolean', 'completed_on' => 'date', 'gallery' => 'array'];
    }

    protected static function booted(): void
    {
        // Règle M01 : pas de publication sans accord écrit du client, document joint.
        // Seule exception : les exemples fictifs de démonstration (is_demo, titre « [DÉMO] », aucun client lié).
        static::saving(function (CaseStudy $c) {
            if ($c->status === 'published' && ! $c->isDemoExample() && (! $c->client_consent || ! $c->consent_document_path)) {
                throw ValidationException::withMessages([
                    'status' => __('Une réalisation ne peut être publiée qu\'avec l\'accord écrit du client, document joint.'),
                ]);
            }
        });
    }

    public function isDemoExample(): bool
    {
        return $this->is_demo
            && $this->client_id === null
            && blank($this->client_display_name)
            && str_starts_with((string) ($this->getAttribute('title')['fr'] ?? ''), \App\Support\DemoContent::PREFIX);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_id');
    }
}
