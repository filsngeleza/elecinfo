<?php

namespace App\Filament\Support;

use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;

/** Onglets par langue pour les champs traduisibles ({"fr": ..., "en": ...}). */
class Tr
{
    /** @param  callable(string $locale, bool $isDefault): array  $fields */
    public static function tabs(callable $fields, string $id = 'langues'): Tabs
    {
        $tabs = [];
        foreach (config('elecinfo.locales') as $l => $label) {
            $tabs[] = Tab::make($label)->key($id.'-'.$l)->schema($fields($l, $l === config('elecinfo.default_locale')));
        }

        return Tabs::make($id)->tabs($tabs)->columnSpanFull();
    }

    public static function labelFr(string $field): \Closure
    {
        return fn ($record) => $record?->tr($field, 'fr');
    }
}
