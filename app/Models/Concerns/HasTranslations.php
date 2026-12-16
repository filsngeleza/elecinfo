<?php

namespace App\Models\Concerns;

/**
 * Champs traduisibles stockés en JSON ({"fr": "...", "en": "..."}).
 * Ajouter une langue = ajouter sa clé dans config/elecinfo.php (ENF-UX-03), sans changer le schéma.
 *
 * @property array<int, string> $translatable
 */
trait HasTranslations
{
    public function initializeHasTranslations(): void
    {
        $this->mergeCasts(array_fill_keys($this->translatable, 'array'));
    }

    /** Valeur dans la langue demandée, sinon dans la langue par défaut, sinon la première disponible. */
    public function tr(string $field, ?string $locale = null): ?string
    {
        $values = $this->getAttribute($field);
        if (! is_array($values)) {
            return $values;
        }
        $locale ??= app()->getLocale();
        $fallback = config('elecinfo.default_locale', 'fr');

        foreach ([$locale, $fallback] as $l) {
            if (isset($values[$l]) && $values[$l] !== '' && $values[$l] !== null) {
                return $values[$l];
            }
        }
        foreach ($values as $v) {
            if ($v !== '' && $v !== null && ! is_array($v)) {
                return $v;
            }
        }
        return null;
    }

    /** Valeur brute (peut être un tableau, ex. liste de prestations) dans la langue courante. */
    public function trRaw(string $field, ?string $locale = null): mixed
    {
        $values = $this->getAttribute($field);
        $locale ??= app()->getLocale();
        return $values[$locale] ?? $values[config('elecinfo.default_locale', 'fr')] ?? null;
    }

    public function hasTranslation(string $field, string $locale): bool
    {
        $values = $this->getAttribute($field);
        return is_array($values) && ! empty($values[$locale]);
    }
}
