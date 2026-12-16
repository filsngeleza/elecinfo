<?php

namespace App\Support;

use App\Models\Service;
use Illuminate\Support\Collection;

/** Données partagées par le gabarit (menu des services), mémorisées pour la durée de la requête. */
class SiteData
{
    private static ?Collection $services = null;

    public static function services(): Collection
    {
        return self::$services ??= Service::query()->published()->orderBy('position')
            ->get(['id', 'domain', 'slug', 'title', 'summary', 'icon', 'position', 'status', 'publish_at', 'unpublish_at']);
    }

    public static function flush(): void
    {
        self::$services = null;
    }
}
