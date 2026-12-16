<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Publication programmée (M01) : le contenu est visible quand status = published,
 * publish_at est passé (ou vide) et unpublish_at n'est pas atteint.
 * La règle est évaluée à chaque requête : aucune tâche cron n'est nécessaire,
 * ce qui convient à l'hébergement OVH Pro (cron horaire seulement).
 */
trait Publishable
{
    public function initializePublishable(): void
    {
        $this->mergeCasts(['publish_at' => 'datetime', 'unpublish_at' => 'datetime']);
    }

    public function scopePublished(Builder $query): Builder
    {
        $now = now();
        return $query->where($this->qualifyColumn('status'), 'published')
            ->where(fn ($q) => $q->whereNull($this->qualifyColumn('publish_at'))->orWhere($this->qualifyColumn('publish_at'), '<=', $now))
            ->where(fn ($q) => $q->whereNull($this->qualifyColumn('unpublish_at'))->orWhere($this->qualifyColumn('unpublish_at'), '>', $now));
    }

    public function isPublished(): bool
    {
        $now = now();
        return $this->status === 'published'
            && ($this->publish_at === null || $this->publish_at <= $now)
            && ($this->unpublish_at === null || $this->unpublish_at > $now);
    }
}
