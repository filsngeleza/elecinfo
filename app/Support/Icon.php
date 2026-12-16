<?php

namespace App\Support;

/** Icônes Lucide (licence ISC) intégrées en SVG en ligne, sans requête réseau supplémentaire. */
class Icon
{
    private static array $cache = [];

    public static function svg(string $name, string $class = 'size-5', ?string $label = null, string $extra = ''): string
    {
        if (! preg_match('/^[a-z0-9-]+$/', $name)) {
            return '';
        }
        if (! isset(self::$cache[$name])) {
            $file = resource_path("svg/lucide/{$name}.svg");
            $raw = is_file($file) ? file_get_contents($file) : '';
            $raw = preg_replace('/<!--.*?-->/s', '', $raw);
            $raw = preg_replace('/\s+class="[^"]*"/', '', $raw);
            $raw = preg_replace('/\s+(width|height)="24"/', '', $raw);
            self::$cache[$name] = trim(preg_replace('/\s+/', ' ', $raw));
        }
        $a11y = $label ? ' role="img" aria-label="'.e($label).'"' : ' aria-hidden="true" focusable="false"';

        return preg_replace('/^<svg/', '<svg class="'.e($class).'"'.$a11y.($extra !== '' ? ' '.$extra : ''), self::$cache[$name], 1);
    }
}
