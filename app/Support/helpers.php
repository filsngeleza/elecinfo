<?php

use App\Services\SettingsRepository;
use Illuminate\Support\Facades\Route;

if (! function_exists('lroute')) {
    /** URL d'une route localisée dans la langue courante (ou celle indiquée). */
    function lroute(string $name, mixed $parameters = [], ?string $locale = null, bool $absolute = true): string
    {
        $locale ??= app()->getLocale();
        return route($locale.'.'.$name, $parameters, $absolute);
    }
}

if (! function_exists('alternate_urls')) {
    /**
     * URLs de la page courante dans chaque langue (sélecteur de langue et balises hreflang).
     * Les contrôleurs de contenus à slug traduit fournissent leurs propres URLs via view()->share('alternates').
     */
    function alternate_urls(): array
    {
        $shared = view()->shared('alternates');
        if (is_array($shared) && $shared) {
            return $shared;
        }
        $route = Route::current();
        $name = $route?->getName();
        $out = [];
        foreach (array_keys(config('elecinfo.locales')) as $locale) {
            if ($name && preg_match('/^(fr|en)\.(.+)$/', $name, $m) && Route::has($locale.'.'.$m[2])) {
                $params = $route->parametersWithoutNulls();
                unset($params['key'], $params['kind']);
                try {
                    $out[$locale] = route($locale.'.'.$m[2], $params);
                    continue;
                } catch (Throwable) {
                }
            }
            $out[$locale] = route($locale.'.home');
        }
        return $out;
    }
}

if (! function_exists('settings')) {
    function settings(?string $key = null, mixed $default = null): mixed
    {
        $repo = app(SettingsRepository::class);
        return $key === null ? $repo : $repo->get($key, $default);
    }
}

if (! function_exists('company')) {
    function company(?string $key = null): mixed
    {
        $c = app(SettingsRepository::class)->company();
        return $key === null ? $c : data_get($c, $key);
    }
}

if (! function_exists('domain_label')) {
    function domain_label(?string $domain, bool $short = false, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $d = config('elecinfo.domains.'.$domain);
        if (! $d) {
            return (string) $domain;
        }
        return $short ? ($d['short'][$locale] ?? $d['short']['fr']) : ($d[$locale] ?? $d['fr']);
    }
}

if (! function_exists('money')) {
    function money(float|string|null $amount, string $currency = 'USD', ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $decimals = $currency === 'CDF' ? 0 : 2;
        $n = $locale === 'fr'
            ? number_format((float) $amount, $decimals, ',', "\u{202F}")
            : number_format((float) $amount, $decimals, '.', ',');
        return $locale === 'fr' ? $n."\u{00A0}".$currency : $currency.' '.$n;
    }
}

if (! function_exists('num')) {
    function num(float|int|null $n, int $decimals = 0, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        return $locale === 'fr' ? number_format((float) $n, $decimals, ',', "\u{202F}") : number_format((float) $n, $decimals, '.', ',');
    }
}

if (! function_exists('phone_href')) {
    function phone_href(string $phone): string
    {
        return 'tel:'.preg_replace('/[^\d+]/', '', $phone);
    }
}
