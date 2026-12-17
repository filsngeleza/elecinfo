<?php

namespace App\Ai;

use App\Models\Document;
use App\Models\PriceItem;
use App\Models\Product;
use App\Models\Quote;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Aides automatiques internes (M19), calculées localement à partir des données de l'entreprise :
 * recherche documentaire, pistes de diagnostic, synthèse de rapport, suggestions de lignes de devis,
 * produits complémentaires et prévision des besoins de stock. Ce sont des propositions : un humain décide.
 */
class Assist
{
    // ------------------------------------------------------------ Recherche documentaire

    /**
     * Recherche en langage courant dans les documents que l'utilisateur a le droit de voir ($visible).
     * Le contenu des fichiers n'est pas lu : titre, étiquettes, description, dossier et nom du fichier.
     *
     * @return list<array{document: Document, score: float, matched: list<string>}>
     */
    public function searchDocuments(Builder $visible, string $query, int $limit = 10): array
    {
        $words = TextMatch::words($query);
        if (! $words) {
            return [];
        }
        $out = [];
        foreach ((clone $visible)->with(['folder', 'latestVersion'])->get() as $doc) {
            $body = implode(' ', [$doc->tags_index, $doc->description, $doc->folder?->name, $doc->latestVersion?->original_name, Document::CATEGORIES[$doc->category] ?? $doc->category]);
            $s = TextMatch::score($words, (string) $doc->title, $body);
            if ($s['score'] > 0) {
                $all = array_flip(TextMatch::words($doc->title.' '.$body));
                $out[] = ['document' => $doc, 'score' => $s['score'] + $s['coverage'], 'matched' => array_values(array_filter($words, fn ($w) => isset($all[$w])))];
            }
        }
        usort($out, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($out, 0, $limit);
    }

    // ------------------------------------------------------------ Pistes de diagnostic

    /**
     * Interventions passées résolues les plus proches (même vocabulaire, bonus même domaine), avec la résolution appliquée.
     *
     * @return list<array{reference: string, title: string, resolution: string, domain: ?string, score: float}>
     */
    public function similarTickets(Ticket $ticket, int $limit = 3): array
    {
        $words = TextMatch::words($ticket->title.' '.$ticket->description.' '.$ticket->equipment);
        if (! $words) {
            return [];
        }
        $out = [];
        Ticket::query()->whereKeyNot($ticket->id)->whereIn('status', ['resolved', 'closed'])->whereNotNull('resolution')
            ->latest('resolved_at')->limit(500)->get(['id', 'reference', 'title', 'description', 'equipment', 'resolution', 'domain'])
            ->each(function (Ticket $t) use ($words, $ticket, &$out) {
                $s = TextMatch::score($words, $t->title.' '.$t->equipment, (string) $t->description);
                if ($s['score'] >= 2 && $s['coverage'] >= 0.25) {
                    $out[] = ['reference' => $t->reference, 'title' => $t->title, 'resolution' => Str::limit((string) $t->resolution, 300), 'domain' => $t->domain,
                        'score' => $s['score'] + ($t->domain === $ticket->domain ? 1 : 0)];
                }
            });
        usort($out, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($out, 0, $limit);
    }

    // ------------------------------------------------------------ Synthèse de rapport

    /** Synthèse courte d'un rapport d'intervention, construite à partir des champs saisis (marquée « générée automatiquement »). */
    public function ticketSummary(Ticket $t): ?string
    {
        if (blank($t->resolution) && blank($t->report_notes)) {
            return null;
        }
        $first = fn (?string $text, int $n) => collect(preg_split('/(?<=[.!?])\s+/', trim((string) $text)))->filter()->take($n)->implode(' ');
        $minutes = (int) $t->timeEntries()->sum('minutes');
        $lines = [
            (Ticket::TYPES[$t->type] ?? $t->type).' · '.domain_label($t->domain).' · '.($t->client?->name ?? '—')
                .($t->resolved_at ? ' · résolue le '.$t->resolved_at->timezone(config('elecinfo.timezone'))->format('d/m/Y') : ''),
            $minutes ? 'Temps passé : '.num($minutes / 60, 1, 'fr').' h' : null,
            $t->materials ? 'Matériel : '.Str::limit(preg_replace('/\s+/', ' ', (string) $t->materials), 160) : null,
            $t->resolution ? 'Travaux : '.$first($t->resolution, 2) : null,
            $t->report_notes ? 'Observations : '.$first($t->report_notes, 1) : null,
            $t->signed_at ? 'Signé par '.$t->signed_by_name : 'Non signé par le client',
        ];

        return implode("\n", array_filter($lines));
    }

    // ------------------------------------------------------------ Lignes de devis

    /** Domaine d'un devis (demande, sinon opportunité). */
    public static function quoteDomain(Quote $q): ?string
    {
        return $q->quoteRequest?->domain ?? $q->opportunity?->domain;
    }

    /**
     * Articles du bordereau les plus fréquents dans les devis acceptés du même domaine (au moins N devis d'historique).
     *
     * @return array{enough: bool, history: int, items: list<array{price_item: PriceItem, share: float, quantity: float}>}
     */
    public function quoteLineSuggestions(Quote $quote): array
    {
        $domain = self::quoteDomain($quote);
        $won = Quote::query()->whereKeyNot($quote->id)->whereIn('status', ['accepted', 'converted'])
            ->where(fn ($q) => $q->whereHas('quoteRequest', fn ($r) => $r->where('domain', $domain))->orWhereHas('opportunity', fn ($o) => $o->where('domain', $domain)))
            ->pluck('id');
        $min = (int) config('ai.quote_suggestions.min_quotes');
        if (! $domain || $won->count() < $min) {
            return ['enough' => false, 'history' => $won->count(), 'items' => []];
        }
        $already = $quote->items()->whereNotNull('price_item_id')->pluck('price_item_id')->all();
        $rows = DB::table('quote_items')->whereIn('quote_id', $won)->whereNotNull('price_item_id')->whereNotIn('price_item_id', $already ?: [0])
            ->selectRaw('price_item_id, COUNT(DISTINCT quote_id) as n, AVG(quantity) as qty')->groupBy('price_item_id')
            ->orderByDesc('n')->limit((int) config('ai.quote_suggestions.max') * 2)->get();
        $items = PriceItem::query()->whereIn('id', $rows->pluck('price_item_id'))->where('is_active', true)->get()->keyBy('id');
        $out = $rows->filter(fn ($r) => isset($items[$r->price_item_id]) && $r->n >= 2)
            ->map(fn ($r) => ['price_item' => $items[$r->price_item_id], 'share' => round($r->n / $won->count() * 100), 'quantity' => round((float) $r->qty, 2)])
            ->take((int) config('ai.quote_suggestions.max'))->values()->all();

        return ['enough' => true, 'history' => $won->count(), 'items' => $out];
    }

    // ------------------------------------------------------------ Produits complémentaires

    public static function catalogIsLargeEnough(): bool
    {
        return Product::query()->published()->count() >= (int) config('ai.recommendations.min_catalog');
    }

    /** Produits souvent commandés avec celui-ci (commandes non annulées), seulement avec un catalogue suffisant. */
    public function complementaryProducts(Product $product, int $limit = 4): Collection
    {
        if (! self::catalogIsLargeEnough()) {
            return collect();
        }
        $orders = DB::table('shop_order_items')->join('shop_orders', 'shop_orders.id', '=', 'shop_order_items.shop_order_id')
            ->where('shop_orders.status', '!=', 'cancelled')->where('shop_order_items.product_id', $product->id)->pluck('shop_order_items.shop_order_id');
        if ($orders->isEmpty()) {
            return collect();
        }
        $pairs = DB::table('shop_order_items')->whereIn('shop_order_id', $orders)->where('product_id', '!=', $product->id)->whereNotNull('product_id')
            ->selectRaw('product_id, COUNT(DISTINCT shop_order_id) as n')->groupBy('product_id')
            ->havingRaw('COUNT(DISTINCT shop_order_id) >= ?', [(int) config('ai.recommendations.min_pair_orders')])
            ->orderByDesc('n')->limit($limit * 2)->pluck('n', 'product_id');

        return Product::query()->published()->whereIn('id', $pairs->keys())->get()
            ->sortByDesc(fn ($p) => $pairs[$p->id])->take($limit)->values();
    }

    // ------------------------------------------------------------ Prévision des besoins de stock

    /**
     * Consommation mensuelle (sorties projet, intervention, vente) des 12 derniers mois complets et prévision du mois suivant :
     * moyenne de la moyenne sur 12 mois et de celle des 3 derniers mois. Uniquement pour les articles ayant au moins 12 mois d'historique.
     *
     * @return array{rows: list<array>, insufficient: int}
     */
    public function stockForecast(?Carbon $today = null): array
    {
        $today ??= today(config('elecinfo.timezone'));
        $minMonths = (int) config('ai.forecast.min_months');
        $start = $today->copy()->startOfMonth()->subMonthsNoOverflow(12);
        $end = $today->copy()->startOfMonth();
        $months = collect(range(0, 11))->map(fn ($i) => $start->copy()->addMonthsNoOverflow($i)->format('Y-m'));
        $rows = [];
        $insufficient = 0;
        foreach (StockItem::query()->where('active', true)->orderBy('name')->get() as $item) {
            $first = StockMovement::query()->where('stock_item_id', $item->id)->min('moved_at');
            if (! $first || Carbon::parse($first)->gt($today->copy()->subMonthsNoOverflow($minMonths))) {
                $insufficient++;

                continue;
            }
            $byMonth = array_fill_keys($months->all(), 0.0);
            StockMovement::query()->where('stock_item_id', $item->id)->where('direction', 'out')->whereIn('reason', ['project', 'ticket', 'sale'])
                ->where('moved_at', '>=', $start->copy()->utc())->where('moved_at', '<', $end->copy()->utc())->get(['quantity', 'moved_at'])
                ->each(function ($m) use (&$byMonth) {
                    $ym = $m->moved_at->copy()->timezone(config('elecinfo.timezone'))->format('Y-m');
                    isset($byMonth[$ym]) && $byMonth[$ym] += (float) $m->quantity;
                });
            $avg12 = array_sum($byMonth) / 12;
            $avg3 = array_sum(array_slice($byMonth, -3)) / 3;
            $forecast = round(($avg12 + $avg3) / 2, 2);
            $available = $item->available();
            $rows[] = ['item' => $item, 'months' => $byMonth, 'avg12' => round($avg12, 2), 'avg3' => round($avg3, 2), 'forecast' => $forecast,
                'available' => $available, 'coverage' => $forecast > 0 ? round($available / $forecast, 1) : null];
        }

        return ['rows' => $rows, 'insufficient' => $insufficient];
    }
}
