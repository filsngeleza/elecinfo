<?php

namespace App\Ai;

use Illuminate\Support\Str;

/**
 * Outils de texte de l'aide automatique : normalisation (minuscules, sans accents), mots utiles
 * (sans mots vides, pluriels simples ramenés au singulier) et score de correspondance.
 */
class TextMatch
{
    private const STOP = ['le', 'la', 'les', 'un', 'une', 'des', 'du', 'de', 'd', 'l', 'et', 'ou', 'a', 'au', 'aux', 'en', 'pour', 'par', 'sur', 'dans', 'avec', 'sans',
        'est', 'sont', 'je', 'j', 'tu', 'il', 'elle', 'nous', 'vous', 'ils', 'on', 'mon', 'ma', 'mes', 'votre', 'vos', 'notre', 'nos', 'ce', 'cet', 'cette', 'ces',
        'qui', 'que', 'quoi', 'quel', 'quelle', 'quels', 'quelles', 'comment', 'combien', 'est-ce', 'pas', 'ne', 'plus', 'tres', 'bien', 'faire', 'fait', 'avoir', 'etre',
        'peut', 'peux', 'pouvez', 'voudrais', 'veux', 'besoin', 'svp', 'merci', 'bonjour', 'chez', 'ai', 'y', 'se', 's', 'si', 'me', 'm', 'moi', 'qu', 'c', 'n',
        'the', 'a', 'an', 'of', 'to', 'in', 'for', 'and', 'or', 'is', 'are', 'i', 'you', 'we', 'my', 'your', 'do', 'does', 'can', 'how', 'what', 'which', 'with', 'on', 'at', 'it', 'be', 'need', 'please', 'hello'];

    public static function normalize(?string $text): string
    {
        $t = Str::lower(Str::ascii(strip_tags((string) $text)));

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $t));
    }

    /** @return list<string> */
    public static function words(?string $text): array
    {
        $out = [];
        foreach (explode(' ', self::normalize($text)) as $w) {
            if ($w === '' || in_array($w, self::STOP, true) || (strlen($w) < 2 && ! ctype_digit($w))) {
                continue;
            }
            $out[] = strlen($w) > 3 ? preg_replace('/(s|x)$/', '', $w) : $w;
        }

        return array_values(array_unique($out));
    }

    /**
     * Score d'un texte pour une requête : chaque mot de la requête trouvé compte 1 (2 s'il est dans le titre).
     * Retourne aussi la part des mots de la requête retrouvés.
     */
    public static function score(array $queryWords, string $title, string $body = ''): array
    {
        if (! $queryWords) {
            return ['score' => 0.0, 'coverage' => 0.0];
        }
        $t = array_flip(self::words($title));
        $b = array_flip(self::words($body));
        $score = 0.0;
        $hits = 0;
        foreach ($queryWords as $w) {
            if (isset($t[$w])) {
                $score += 2;
                $hits++;
            } elseif (isset($b[$w])) {
                $score += 1;
                $hits++;
            }
        }

        return ['score' => $score, 'coverage' => $hits / count($queryWords)];
    }

    /** Présence d'un mot-clé (ou d'une expression) dans un texte normalisé. */
    public static function contains(string $normalized, string $keyword): bool
    {
        return (bool) preg_match('/(^| )'.preg_quote(self::normalize($keyword), '/').'s?( |$)/', $normalized);
    }

    /** Extrait d'un texte autour du premier mot trouvé. */
    public static function snippet(string $text, array $queryWords, int $length = 220): string
    {
        $plain = trim(preg_replace('/\s+/', ' ', strip_tags($text)));
        $norm = Str::lower(Str::ascii($plain));
        $pos = null;
        foreach ($queryWords as $w) {
            $p = strpos($norm, $w);
            if ($p !== false && ($pos === null || $p < $pos)) {
                $pos = $p;
            }
        }
        $start = max(0, ($pos ?? 0) - 60);
        $out = Str::substr($plain, $start, $length);

        return ($start > 0 ? '… ' : '').trim($out).(Str::length($plain) > $start + $length ? ' …' : '');
    }
}
