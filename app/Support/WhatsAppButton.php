<?php

namespace App\Support;

use App\Services\SettingsRepository;

/**
 * Bouton WhatsApp flottant du site public.
 * Le numéro vient de « Paramètres > Coordonnées » ; les textes et l'invitation de « Site web > Bouton WhatsApp ».
 */
class WhatsAppButton
{
    /** Clés enregistrées dans la table settings. */
    public const KEYS = ['whatsapp.enabled', 'whatsapp.bubble_delay', 'whatsapp.greeting', 'whatsapp.message'];

    public const DEFAULT_DELAY = 8;

    /** Données prêtes pour la vue, ou null si le bouton est masqué ou sans numéro. */
    public static function forView(?string $pageTitle = null, ?string $locale = null): ?array
    {
        $repo = app(SettingsRepository::class);
        $all = $repo->all();
        $locale ??= app()->getLocale();

        if (($all['whatsapp.enabled'] ?? true) === false) {
            return null;
        }
        $number = preg_replace('/\D+/', '', (string) company('whatsapp'));
        if (! $number) {
            return null;
        }

        $greeting = self::localized($all['whatsapp.greeting'] ?? null, $locale)
            ?? __('Bonjour ! Un projet solaire, électrique ou informatique ? Écrivez-nous sur WhatsApp.', [], $locale);
        $message = self::localized($all['whatsapp.message'] ?? null, $locale)
            ?? __('Bonjour ELECINFO, je vous écris depuis la page « :page ».', [], $locale);
        $page = trim((string) $pageTitle) ?: __('Accueil', [], $locale);
        $message = str_replace([':page', '{page}'], $page, $message);

        $delay = $all['whatsapp.bubble_delay'] ?? null;
        $delay = is_numeric($delay) ? (int) $delay : self::DEFAULT_DELAY;

        return [
            'number' => $number,
            'url' => 'https://wa.me/'.$number.'?text='.rawurlencode($message),
            'greeting' => $delay >= 0 ? $greeting : null, // délai négatif = pas d'invitation
            'delay' => max(0, $delay),
        ];
    }

    private static function localized(mixed $value, string $locale): ?string
    {
        if (! is_array($value)) {
            return null;
        }
        foreach ([$locale, config('elecinfo.default_locale', 'fr')] as $l) {
            if (! empty($value[$l]) && is_string($value[$l])) {
                return trim($value[$l]);
            }
        }

        return null;
    }
}
