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
    public const KEYS = ['whatsapp.enabled', 'whatsapp.bubble_delay', 'whatsapp.greeting', 'whatsapp.message', 'whatsapp.status', 'whatsapp.quick_replies', 'whatsapp.show_call'];

    /** Nombre maximal de messages rapides affichés dans la fenêtre. */
    public const MAX_QUICK_REPLIES = 6;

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
            ?? __('Bonjour 👋 Bienvenue chez ELECINFO. Comment pouvons-nous vous aider aujourd\'hui ?', [], $locale);
        $message = self::localized($all['whatsapp.message'] ?? null, $locale)
            ?? __('Bonjour ELECINFO, je vous écris depuis la page « :page ».', [], $locale);
        $page = trim((string) $pageTitle) ?: __('Accueil', [], $locale);
        $message = str_replace([':page', '{page}'], $page, $message);
        $status = self::localized($all['whatsapp.status'] ?? null, $locale) ?? __('En ligne · Réponse sur WhatsApp', [], $locale);

        $quick = self::localizedList($all['whatsapp.quick_replies'] ?? null, $locale) ?? [
            __('Bonjour ELECINFO, je souhaite obtenir des informations sur vos services.', [], $locale),
            __('Bonjour, je voudrais un devis pour une installation solaire.', [], $locale),
            __('Bonjour, je voudrais un devis pour une installation électrique.', [], $locale),
            __('Bonjour, j\'ai besoin d\'une intervention de dépannage.', [], $locale),
        ];

        $delay = $all['whatsapp.bubble_delay'] ?? null;
        $delay = is_numeric($delay) ? (int) $delay : self::DEFAULT_DELAY;

        $phone = null;
        if (($all['whatsapp.show_call'] ?? true) !== false) {
            $first = (array) company('phones');
            $phone = preg_replace('/[^0-9+]/', '', (string) ($first[0] ?? '')) ?: null;
        }

        return [
            'number' => $number,
            'url' => 'https://wa.me/'.$number.'?text='.rawurlencode($message),
            'message' => $message,
            'greeting' => $greeting,
            'status' => $status,
            'quick' => array_slice($quick, 0, self::MAX_QUICK_REPLIES),
            'phone' => $phone,
            'city' => (string) company('city'),
            'notify' => $delay >= 0, // délai négatif = pas de pastille d'invitation
            'delay' => max(0, $delay),
        ];
    }

    /** Liste par langue ({"fr": ["…"], "en": ["…"]}) ; null si rien n'est saisi. */
    private static function localizedList(mixed $value, string $locale): ?array
    {
        if (! is_array($value)) {
            return null;
        }
        foreach ([$locale, config('elecinfo.default_locale', 'fr')] as $l) {
            $items = array_values(array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', (array) ($value[$l] ?? [])), fn ($v) => $v !== ''));
            if ($items) {
                return $items;
            }
        }

        return null;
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
