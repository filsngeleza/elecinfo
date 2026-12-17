<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Str;

/**
 * Recherche plein texte tolérante aux fautes (M06), sans service externe.
 * Le texte est normalisé (minuscules, sans accents, « 200ah » → « 200 ah ») ; chaque mot cherché doit correspondre
 * à un mot de l'index du produit : exact, début de mot, ou à une ou deux fautes près (distance de Levenshtein,
 * 1 faute jusqu'à 5 lettres, 2 au-delà). Les nombres doivent correspondre exactement.
 * Le calcul se fait en PHP sur les produits publiés : adapté à un catalogue de quelques milliers de références.
 */
class ShopSearch
{
    private const STOP = ['de', 'du', 'des', 'la', 'le', 'les', 'et', 'en', 'pour', 'a', 'un', 'une', 'the', 'of', 'for', 'and', 'with', 'avec'];

    /** @return list<string> */
    public function tokens(string $text): array
    {
        $t = mb_strtolower(Str::ascii($text));
        $t = preg_replace('/(\d)([a-z])/', '$1 $2', $t);
        $t = preg_replace('/([a-z])(\d)/', '$1 $2', $t);
        $t = preg_replace('/[^a-z0-9]+/', ' ', $t);

        return array_values(array_unique(array_filter(explode(' ', $t), fn ($w) => $w !== '' && ! in_array($w, self::STOP, true))));
    }

    public function indexFor(Product $p): string
    {
        $parts = [$p->brand, $p->sku, $p->category];
        foreach (['fr', 'en'] as $l) {
            $parts[] = $p->tr('name', $l);
        }
        foreach (($p->features ?? []) as $key => $v) {
            if ($v !== null && $v !== '' && isset(Product::FEATURES[$key])) {
                $parts[] = $v.' '.Product::FEATURES[$key][2];
            }
        }

        return implode(' ', $this->tokens(implode(' ', array_filter($parts))));
    }

    /**
     * Identifiants des produits publiés correspondant à la recherche, du plus pertinent au moins pertinent.
     *
     * @return list<int>
     */
    public function search(string $q, ?array $restrictTo = null): array
    {
        $tokens = $this->tokens($q);
        if (! $tokens) {
            return [];
        }
        $rows = Product::query()->published()->when($restrictTo !== null, fn ($w) => $w->whereIn('id', $restrictTo ?: [0]))
            ->limit(5000)->pluck('search_index', 'id');
        $scores = [];
        foreach ($rows as $id => $index) {
            $words = explode(' ', (string) $index);
            $score = 0;
            foreach ($tokens as $tok) {
                $best = $this->match($tok, $words);
                if ($best === 0) {
                    continue 2;
                }
                $score += $best;
            }
            $scores[$id] = $score;
        }
        arsort($scores);

        return array_keys($scores);
    }

    private function match(string $tok, array $words): int
    {
        $best = 0;
        $numeric = ctype_digit($tok);
        $len = strlen($tok);
        $allowed = $len <= 3 ? 0 : ($len <= 5 ? 1 : 2);
        foreach ($words as $w) {
            if ($w === $tok) {
                return 3;
            }
            if ($numeric) {
                continue;
            }
            if ($len >= 3 && str_starts_with($w, $tok)) {
                $best = max($best, 2);
            } elseif ($allowed && ! ctype_digit($w) && abs(strlen($w) - $len) <= $allowed && levenshtein($tok, $w) <= $allowed) {
                $best = max($best, 1);
            }
        }

        return $best;
    }
}
