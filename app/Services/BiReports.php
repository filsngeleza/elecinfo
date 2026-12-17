<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Quote;
use App\Models\QuoteRequest;
use App\Models\StockItem;
use App\Models\Ticket;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tableaux de bord de direction (M18). Chaque indicateur est calculé à partir des données des modules
 * sources, avec les mêmes règles que ces modules : CA et créances = rapports M08, valorisation = M07,
 * avancement = M05, délais = horodatages M04. Les montants ne sont jamais convertis d'une devise à l'autre.
 *
 * Filtres : $f = ['from' => 'Y-m-d', 'to' => 'Y-m-d', 'domain' => ?string, 'currency' => ?string], dates locales (Kinshasa).
 */
class BiReports
{
    public const MAX_MONTHS = 24;

    public function __construct(private FinanceReports $finance, private InvoiceService $invoices, private StockService $stock, private ProjectService $projects) {}

    /** Bornes UTC d'une période en dates locales, pour les colonnes horodatées. */
    public static function bounds(string $from, string $to): array
    {
        $tz = config('elecinfo.timezone');

        return [Carbon::parse($from, $tz)->startOfDay()->utc(), Carbon::parse($to, $tz)->endOfDay()->utc()];
    }

    /** Période précédente de même durée, et même période un an plus tôt. */
    public static function comparisons(string $from, string $to): array
    {
        $a = Carbon::parse($from);
        $b = Carbon::parse($to);
        $days = (int) $a->diffInDays($b) + 1;

        return [
            'previous' => ['from' => $a->copy()->subDays($days)->toDateString(), 'to' => $a->copy()->subDay()->toDateString()],
            'last_year' => ['from' => $a->copy()->subYear()->toDateString(), 'to' => $b->copy()->subYear()->toDateString()],
        ];
    }

    /** Mois couverts par la période (au plus 24, les plus récents). */
    public static function months(string $from, string $to): array
    {
        $m = Carbon::parse($from)->startOfMonth();
        $end = Carbon::parse($to)->startOfMonth();
        $out = [];
        while ($m <= $end) {
            $out[] = $m->format('Y-m');
            $m->addMonth();
        }

        return array_slice($out, -self::MAX_MONTHS);
    }

    public static function trend(?float $current, ?float $base): ?float
    {
        return $current === null || ! $base ? null : round(($current - $base) / abs($base) * 100, 1);
    }

    // ---------------------------------------------------------------- Chiffre d'affaires

    /** Factures prises en compte dans le CA (mêmes règles que le rapport M08 : acomptes et définitives émises, moins les avoirs). */
    private function revenueInvoices(string $from, string $to, ?string $domain, ?string $currency): Collection
    {
        return Invoice::query()->whereIn('type', [...Invoice::REVENUE_TYPES, 'credit_note'])
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->whereDate('issued_on', '>=', $from)->whereDate('issued_on', '<=', $to)
            ->when($domain, fn ($q) => $q->where('domain', $domain))
            ->when($currency, fn ($q) => $q->where('currency', $currency))
            ->get();
    }

    /** CA HT par devise : total, par mois, par domaine, et comparaison avec la période précédente et l'année précédente. */
    public function revenue(array $f): array
    {
        $months = self::months($f['from'], $f['to']);
        $list = $this->revenueInvoices($f['from'], $f['to'], $f['domain'], $f['currency']);
        $cmp = self::comparisons($f['from'], $f['to']);
        $totals = $this->finance->revenue($f['from'], $f['to'], $f['domain'], $f['currency']);
        $prev = $this->finance->revenue($cmp['previous']['from'], $cmp['previous']['to'], $f['domain'], $f['currency']);
        $ly = $this->finance->revenue($cmp['last_year']['from'], $cmp['last_year']['to'], $f['domain'], $f['currency']);

        $out = [];
        foreach ($totals as $cur => $t) {
            $rows = $list->where('currency', $cur);
            $byMonth = array_fill_keys($months, 0.0);
            $byDomain = [];
            foreach ($rows as $inv) {
                $ht = $this->invoices->revenueHt($inv);
                $ym = $inv->issued_on->format('Y-m');
                if (array_key_exists($ym, $byMonth)) {
                    $byMonth[$ym] += $ht;
                }
                $byDomain[$inv->domain ?: 'none'] = ($byDomain[$inv->domain ?: 'none'] ?? 0.0) + $ht;
            }
            arsort($byDomain);
            $out[$cur] = [
                'ht' => $t['ht'], 'ttc' => $t['ttc'], 'count' => $t['count'],
                'previous' => $prev[$cur]['ht'] ?? 0.0, 'last_year' => $ly[$cur]['ht'] ?? 0.0,
                'trend_previous' => self::trend($t['ht'], $prev[$cur]['ht'] ?? 0.0),
                'trend_last_year' => self::trend($t['ht'], $ly[$cur]['ht'] ?? 0.0),
                'months' => array_map(fn ($v) => round($v, 2), $byMonth),
                'domains' => array_map(fn ($v) => round($v, 2), $byDomain),
            ];
        }

        return $out;
    }

    // ---------------------------------------------------------------- CRM

    /** Clients, prospects (fiches actives à la date de fin) et nouveaux comptes créés sur la période. */
    public function crm(array $f): array
    {
        [$a, $b] = self::bounds($f['from'], $f['to']);
        $base = fn () => Client::query()->where('created_at', '<=', $b);
        $cmp = self::comparisons($f['from'], $f['to']);
        [$pa, $pb] = self::bounds($cmp['previous']['from'], $cmp['previous']['to']);
        $new = Client::query()->whereBetween('created_at', [$a, $b])->count();
        $newPrev = Client::query()->whereBetween('created_at', [$pa, $pb])->count();

        return [
            'clients' => $base()->where('status', 'client')->count(),
            'prospects' => $base()->where('status', 'prospect')->count(),
            'inactive' => $base()->where('status', 'inactive')->count(),
            'new' => $new,
            'new_prospects' => Client::query()->whereBetween('created_at', [$a, $b])->where('status', 'prospect')->count(),
            'new_previous' => $newPrev,
            'trend_previous' => self::trend($new, $newPrev),
        ];
    }

    // ---------------------------------------------------------------- Conversion

    /**
     * Entonnoir sur la cohorte des demandes de devis reçues pendant la période :
     * demandes → demandes ayant reçu au moins un devis envoyé → demandes dont un devis a été accepté (commande).
     * Les taux sont calculés étape par étape et de bout en bout.
     */
    public function conversion(array $f): array
    {
        [$a, $b] = self::bounds($f['from'], $f['to']);
        $ids = QuoteRequest::query()->whereBetween('created_at', [$a, $b])
            ->when($f['domain'], fn ($q) => $q->where('domain', $f['domain']))
            ->whereNotIn('status', ['cancelled'])->pluck('id');
        $quoted = Quote::query()->whereIn('quote_request_id', $ids)->whereNotNull('sent_at')->distinct()->pluck('quote_request_id');
        $won = Quote::query()->whereIn('quote_request_id', $quoted)->whereIn('status', DashboardMetrics::WON_QUOTES)->distinct()->pluck('quote_request_id');
        $r = fn ($n, $d) => $d ? round($n / $d * 100, 1) : null;

        return [
            'requests' => $ids->count(), 'quoted' => $quoted->count(), 'won' => $won->count(),
            'rate_quoted' => $r($quoted->count(), $ids->count()),
            'rate_won' => $r($won->count(), $quoted->count()),
            'rate_overall' => $r($won->count(), $ids->count()),
        ];
    }

    // ---------------------------------------------------------------- Projets

    /** Projets par statut ; avancement physique et financier des projets en cours (calcul M05). */
    public function projects(array $f): array
    {
        $types = array_key_exists((string) $f['domain'], Project::TYPES) ? $f['domain'] : null;
        $q = fn () => Project::query()->when($types, fn ($q) => $q->where('type', $types));
        $active = $q()->where('status', 'active')->with('client')->orderBy('code')->get()->map(function (Project $p) {
            $pr = $this->projects->progress($p);

            return ['code' => $p->code, 'title' => $p->title, 'client' => $p->client?->name, 'end' => $p->end_date?->toDateString(),
                'physical' => $pr['physical'], 'financial' => $pr['financial'], 'late' => $p->end_date && $p->end_date->isPast() && $pr['physical'] < 100];
        });

        return [
            'by_status' => collect(Project::STATUSES)->map(fn ($label, $k) => $q()->where('status', $k)->count())->all(),
            'active' => $active->count(),
            'avg_physical' => $active->isEmpty() ? null : round($active->avg('physical'), 1),
            'late' => $active->where('late', true)->count(),
            'rows' => $active->values()->all(),
        ];
    }

    // ---------------------------------------------------------------- Rentabilité

    /** Marge par projet (calcul M08 : recettes HT facturées moins coûts réels) et cumul par secteur et devise. */
    public function profitability(array $f): array
    {
        $types = array_key_exists((string) $f['domain'], Project::TYPES) ? $f['domain'] : null;
        $rows = Project::query()->with('client')->withSum('expenses', 'amount')
            ->when($types, fn ($q) => $q->where('type', $types))
            ->when($f['currency'], fn ($q) => $q->where('currency', $f['currency']))
            ->orderByDesc('id')->get()
            ->map(fn (Project $p) => [...$this->finance->projectMargin($p), 'type' => $p->type]);
        $sectors = $rows->groupBy(fn ($r) => $r['type'].'|'.$r['currency'])->map(function ($g) {
            $rev = round($g->sum('revenue'), 2);
            $cost = round($g->sum('costs'), 2);

            return ['type' => $g->first()['type'], 'currency' => $g->first()['currency'], 'projects' => $g->count(), 'revenue' => $rev, 'costs' => $cost,
                'margin' => round($rev - $cost, 2), 'margin_pct' => $rev > 0 ? round(($rev - $cost) / $rev * 100, 1) : null];
        })->sortBy('type')->values();

        return ['projects' => $rows->values()->all(), 'sectors' => $sectors->all()];
    }

    // ---------------------------------------------------------------- Créances

    /** Balance âgée à la date de fin (rapport M08). */
    public function receivables(array $f): array
    {
        return $this->finance->aging($f['to'], $f['domain'], $f['currency']);
    }

    // ---------------------------------------------------------------- Stock

    /** Valorisation au CMP à la date de fin (M07) et articles actifs au niveau du seuil ou en dessous. */
    public function stock(array $f): array
    {
        $v = $this->stock->valuation(Carbon::parse($f['to'], config('elecinfo.timezone')));
        $low = StockItem::query()->where('active', true)->where('min_qty', '>', 0)->orderBy('name')->get()
            ->filter(fn (StockItem $i) => $i->isLow())
            ->map(fn (StockItem $i) => ['sku' => $i->sku, 'name' => $i->name, 'available' => $i->available(), 'min' => (float) $i->min_qty, 'unit' => $i->unit])
            ->values();

        return ['total_usd' => $v['total_usd'], 'total_cdf' => $v['total_cdf'], 'rate' => $v['rate'], 'items' => count($v['rows']), 'low' => $low->all()];
    }

    // ---------------------------------------------------------------- Interventions

    private function ticketQuery(array $f)
    {
        return Ticket::query()->when($f['domain'], fn ($q) => $q->where('domain', $f['domain']))->where('status', '!=', 'cancelled');
    }

    /** Heures entre l'ouverture et la résolution. */
    private static function resolutionHours(Ticket $t): float
    {
        return round($t->created_at->diffInMinutes($t->resolved_at) / 60, 1);
    }

    /**
     * Interventions ouvertes et résolues sur la période, délai moyen de résolution (ouverture → résolution, en heures)
     * et respect du délai cible (résolues avant l'échéance) ; séries mensuelles.
     */
    public function interventions(array $f): array
    {
        [$a, $b] = self::bounds($f['from'], $f['to']);
        $months = self::months($f['from'], $f['to']);
        $tz = config('elecinfo.timezone');
        $opened = $this->ticketQuery($f)->whereBetween('created_at', [$a, $b])->get(['id', 'created_at']);
        $resolved = $this->ticketQuery($f)->whereNotNull('resolved_at')->whereBetween('resolved_at', [$a, $b])->get(['id', 'created_at', 'resolved_at', 'due_at']);
        $withDue = $resolved->whereNotNull('due_at');
        $cmp = self::comparisons($f['from'], $f['to']);
        [$pa, $pb] = self::bounds($cmp['previous']['from'], $cmp['previous']['to']);
        $prevResolved = $this->ticketQuery($f)->whereNotNull('resolved_at')->whereBetween('resolved_at', [$pa, $pb])->get(['id', 'created_at', 'resolved_at']);
        $avg = $resolved->isEmpty() ? null : round($resolved->avg(fn ($t) => self::resolutionHours($t)), 1);
        $avgPrev = $prevResolved->isEmpty() ? null : round($prevResolved->avg(fn ($t) => self::resolutionHours($t)), 1);

        $series = ['opened' => array_fill_keys($months, 0), 'resolved' => array_fill_keys($months, 0)];
        foreach ($opened as $t) {
            $ym = $t->created_at->copy()->timezone($tz)->format('Y-m');
            isset($series['opened'][$ym]) && $series['opened'][$ym]++;
        }
        foreach ($resolved as $t) {
            $ym = $t->resolved_at->copy()->timezone($tz)->format('Y-m');
            isset($series['resolved'][$ym]) && $series['resolved'][$ym]++;
        }

        return [
            'opened' => $opened->count(), 'resolved' => $resolved->count(),
            'backlog' => $this->ticketQuery($f)->whereNotIn('status', DashboardMetrics::CLOSED_TICKETS)->count(),
            'avg_hours' => $avg, 'avg_hours_previous' => $avgPrev, 'trend_previous' => self::trend($avg, $avgPrev),
            'sla' => $withDue->isEmpty() ? null : round($withDue->filter(fn ($t) => $t->resolved_at <= $t->due_at)->count() / $withDue->count() * 100, 1),
            'months' => $series,
        ];
    }

    /** Par technicien : interventions résolues sur la période, délai moyen, respect du délai cible et note moyenne. */
    public function teams(array $f): array
    {
        [$a, $b] = self::bounds($f['from'], $f['to']);
        $tickets = $this->ticketQuery($f)->whereNotNull('resolved_at')->whereBetween('resolved_at', [$a, $b])->with('technicians:id,name')->get();
        $rows = [];
        foreach ($tickets as $t) {
            foreach ($t->technicians as $u) {
                $rows[$u->id] ??= ['name' => $u->name, 'resolved' => 0, 'hours' => [], 'due' => 0, 'on_time' => 0, 'ratings' => []];
                $rows[$u->id]['resolved']++;
                $rows[$u->id]['hours'][] = self::resolutionHours($t);
                if ($t->due_at) {
                    $rows[$u->id]['due']++;
                    $rows[$u->id]['on_time'] += $t->resolved_at <= $t->due_at ? 1 : 0;
                }
                if ($t->satisfaction_rating) {
                    $rows[$u->id]['ratings'][] = (int) $t->satisfaction_rating;
                }
            }
        }

        return collect($rows)->map(fn ($r) => [
            'name' => $r['name'], 'resolved' => $r['resolved'],
            'avg_hours' => round(array_sum($r['hours']) / count($r['hours']), 1),
            'sla' => $r['due'] ? round($r['on_time'] / $r['due'] * 100, 1) : null,
            'rating' => $r['ratings'] ? round(array_sum($r['ratings']) / count($r['ratings']), 2) : null,
        ])->sortByDesc('resolved')->values()->all();
    }

    // ---------------------------------------------------------------- Satisfaction

    /** Note moyenne (1 à 5) des évaluations reçues sur la période, répartition, évolution mensuelle et comparaison. */
    public function satisfaction(array $f): array
    {
        $tz = config('elecinfo.timezone');
        $rated = function (string $from, string $to) use ($f) {
            [$a, $b] = self::bounds($from, $to);

            return Ticket::query()->whereNotNull('satisfaction_rating')->whereBetween('rated_at', [$a, $b])
                ->when($f['domain'], fn ($q) => $q->where('domain', $f['domain']))->get(['id', 'satisfaction_rating', 'rated_at']);
        };
        $list = $rated($f['from'], $f['to']);
        $cmp = self::comparisons($f['from'], $f['to']);
        $prev = $rated($cmp['previous']['from'], $cmp['previous']['to']);
        $avg = $list->isEmpty() ? null : round($list->avg('satisfaction_rating'), 2);
        $avgPrev = $prev->isEmpty() ? null : round($prev->avg('satisfaction_rating'), 2);
        $months = [];
        foreach (self::months($f['from'], $f['to']) as $ym) {
            $g = $list->filter(fn ($t) => $t->rated_at->copy()->timezone($tz)->format('Y-m') === $ym);
            $months[$ym] = $g->isEmpty() ? null : round($g->avg('satisfaction_rating'), 2);
        }

        return [
            'count' => $list->count(), 'average' => $avg, 'previous' => $avgPrev,
            'delta' => $avg !== null && $avgPrev !== null ? round($avg - $avgPrev, 2) : null,
            'distribution' => collect(range(1, 5))->mapWithKeys(fn ($n) => [$n => $list->where('satisfaction_rating', $n)->count()])->all(),
            'months' => $months,
            'shop_reviews' => (float) DB::table('product_reviews')->where('status', 'approved')->avg('rating') ?: null,
        ];
    }
}
