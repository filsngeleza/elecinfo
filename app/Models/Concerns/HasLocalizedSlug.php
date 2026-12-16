<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait HasLocalizedSlug
{
    public function scopeWhereSlug(Builder $query, string $slug, ?string $locale = null): Builder
    {
        $locale ??= app()->getLocale();
        return $query->where('slug->'.$locale, $slug);
    }

    public function slugFor(?string $locale = null): ?string
    {
        return $this->tr('slug', $locale);
    }
}
