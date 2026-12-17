<?php

namespace App\Support;

use App\Models\SiteText;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Textes du site public modifiables depuis l'administration.
 *
 * Chaque chaîne __('…') des vues publiques est une clé en français. sync() les recense dans la table site_texts ;
 * un texte modifié (fr ou en) remplace la traduction d'origine à l'affichage (voir App\Translation\SiteTextLoader).
 */
class SiteTexts
{
    /** Vues du site public analysées (chemins relatifs à resources/views). */
    public const VIEW_DIRS = ['site', 'partials', 'layouts', 'components', 'seo'];

    /** Nom lisible de la zone du site, d'après le chemin de la vue. */
    public const PAGE_LABELS = [
        'site/home' => 'Accueil',
        'site/contact' => 'Contact',
        'site/faq' => 'Questions fréquentes',
        'site/simulator' => 'Simulateur solaire',
        'site/partners' => 'Partenaires',
        'site/mail' => 'Messagerie',
        'site/thanks' => 'Page de remerciement',
        'site/page' => 'Pages de contenu',
        'site/offline' => 'Hors ligne',
        'site/quote-public' => 'Devis en ligne (client)',
        'site/invoice-pay' => 'Paiement de facture',
        'site/payment-status' => 'Paiement de facture',
        'site/payment-sandbox' => 'Paiement de facture',
        'site/services' => 'Services',
        'site/cases' => 'Réalisations et projets',
        'site/blog' => 'Actualités',
        'site/careers' => 'Carrières',
        'site/shop' => 'Boutique',
        'site/forms' => 'Formulaires (devis, intervention, contact)',
        'site/partials' => 'Éléments communs (cartes, en-têtes de page)',
        'partials/header' => 'En-tête et menu',
        'partials/footer' => 'Pied de page',
        'partials/consent' => 'Bandeau cookies',
        'partials/assistant' => 'Assistant « Une question ? »',
        'partials' => 'Éléments communs',
        'layouts' => 'Mise en page générale',
        'components' => 'Éléments communs',
        'seo' => 'Référencement',
    ];

    private const CACHE_PREFIX = 'site_texts.overrides.';

    /** @var array<string, array<string, string>> */
    private static array $memo = [];

    /**
     * Toutes les clés __() des vues publiques, avec leur zone.
     *
     * @return array<string, string> clé => zone
     */
    public static function scan(): array
    {
        $found = [];
        foreach (self::VIEW_DIRS as $dir) {
            $base = resource_path('views/'.$dir);
            if (! is_dir($base)) {
                continue;
            }
            foreach (File::allFiles($base) as $file) {
                if (! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }
                $relative = $dir.'/'.str_replace('\\', '/', substr($file->getRelativePathname(), 0, -strlen('.blade.php')));
                $page = self::pageFor($relative);
                foreach (self::keysIn($file->getContents()) as $key) {
                    $found[$key] ??= $page;
                }
            }
        }
        ksort($found);

        return $found;
    }

    /** @return list<string> */
    public static function keysIn(string $source): array
    {
        $keys = [];
        preg_match_all('/__\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'/s', $source, $single);
        preg_match_all('/__\(\s*"((?:[^"\\\\]|\\\\.)*)"/s', $source, $double);
        foreach ($single[1] as $k) {
            $keys[] = str_replace(["\\'", '\\\\'], ["'", '\\'], $k);
        }
        foreach ($double[1] as $k) {
            if (! str_contains($k, '$')) {   // chaîne PHP interpolée : pas une clé fixe
                $keys[] = stripcslashes($k);
            }
        }

        return array_values(array_unique(array_filter($keys, fn ($k) => trim($k) !== '')));
    }

    public static function pageFor(string $relativeView): string
    {
        $best = null;
        foreach (self::PAGE_LABELS as $prefix => $label) {
            if (($relativeView === $prefix || str_starts_with($relativeView, $prefix.'/')) && ($best === null || strlen($prefix) > strlen($best))) {
                $best = $prefix;
            }
        }

        return $best !== null ? self::PAGE_LABELS[$best] : $relativeView;
    }

    /**
     * Recense les textes des vues dans site_texts : ajoute les nouveaux, met à jour leur zone,
     * marque « hors usage » ceux qui ont disparu des vues (sans effacer les modifications).
     *
     * @return array{added: int, total: int}
     */
    public static function sync(): array
    {
        $scanned = self::scan();
        $existing = SiteText::query()->pluck('id', 'key_hash')->all();
        $now = now();
        $rows = [];
        foreach ($scanned as $key => $page) {
            $hash = sha1($key);
            if (! isset($existing[$hash])) {
                $rows[] = ['key_hash' => $hash, 'key' => $key, 'page' => $page, 'in_use' => true, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            SiteText::query()->insert($chunk);
        }

        $hashes = array_map('sha1', array_keys($scanned));
        SiteText::query()->whereNotIn('key_hash', $hashes)->where('in_use', true)->update(['in_use' => false]);
        SiteText::query()->whereIn('key_hash', $hashes)->where('in_use', false)->update(['in_use' => true]);
        foreach (SiteText::query()->whereIn('key_hash', $hashes)->get(['id', 'key', 'page']) as $text) {
            if (($scanned[$text->key] ?? $text->page) !== $text->page) {
                $text->forceFill(['page' => $scanned[$text->key]])->saveQuietly();
            }
        }
        self::flush();

        return ['added' => count($rows), 'total' => count($scanned)];
    }

    /**
     * Textes modifiés pour une langue.
     *
     * @return array<string, string> clé => texte affiché
     */
    public static function overrides(string $locale): array
    {
        if (! in_array($locale, ['fr', 'en'], true)) {
            return [];
        }
        if (isset(self::$memo[$locale])) {
            return self::$memo[$locale];
        }
        try {
            if (! Schema::hasTable('site_texts')) {
                return self::$memo[$locale] = [];
            }

            return self::$memo[$locale] = Cache::rememberForever(self::CACHE_PREFIX.$locale, fn () => SiteText::query()
                ->whereNotNull($locale)->where($locale, '!=', '')
                ->pluck($locale, 'key')->all());
        } catch (Throwable) {
            return [];   // base indisponible : on garde les textes d'origine
        }
    }

    public static function flush(): void
    {
        self::$memo = [];
        foreach (['fr', 'en'] as $l) {
            Cache::forget(self::CACHE_PREFIX.$l);
        }
        if (app()->bound('translator')) {
            app('translator')->setLoaded([]);
        }
    }

    public static function originalEn(string $key): string
    {
        static $en = null;
        $en ??= json_decode((string) @file_get_contents(lang_path('en.json')), true) ?: [];

        return $en[$key] ?? '';
    }

    /** Variables :nom présentes dans un texte (elles doivent être conservées). */
    public static function placeholders(string $text): array
    {
        preg_match_all('/:([A-Za-z_][A-Za-z0-9_]*)/', $text, $m);
        $names = array_values(array_unique($m[1]));
        sort($names);

        return $names;
    }
}
