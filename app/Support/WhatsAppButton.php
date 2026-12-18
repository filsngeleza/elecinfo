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
        $status = self::localized($all['whatsapp.status'] ?? null, $locale) ?? __('En ligne · Répond rapidement', [], $locale);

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

    /** Logo WhatsApp (Simple Icons, licence CC0) en SVG en ligne. */
    public static function icon(string $class = 'size-6 fill-current'): string
    {
        return '<svg viewBox="0 0 24 24" class="'.e($class).'" aria-hidden="true" focusable="false"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>';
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
