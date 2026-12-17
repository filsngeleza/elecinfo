<?php

namespace App\Filament\Pages;

use App\Filament\Support\ChartStyle;
use App\Models\Project;
use App\Services\Audit;
use App\Services\BiReports;
use App\Services\DashboardMetrics;
use App\Services\FinanceReports;
use App\Support\BrandedPdf;
use App\Support\Xlsx;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

/**
 * Tableau de bord de direction (M18) : CA, CRM, conversion, projets, rentabilité, créances, stock,
 * interventions, performance des équipes et satisfaction. Filtres période / domaine / devise ;
 * chaque section s'exporte en Excel et en PDF. Les sections financières, stock et équipes suivent leurs droits.
 */
class BiDashboard extends Page
{
    protected string $view = 'filament.pages.bi-dashboard';

    protected static string|\UnitEnum|null $navigationGroup = 'Pilotage';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationLabel = 'Tableau de bord direction';

    protected static ?string $title = 'Tableau de bord direction';

    protected static ?string $slug = 'pilotage/tableau-de-bord';

    protected static ?int $navigationSort = 1;

    public const SECTIONS = [
        'revenue' => ['Chiffre d\'affaires', 'finance.reports'],
        'crm' => ['Clients et prospects', null],
        'conversion' => ['Taux de conversion', null],
        'projects' => ['Projets en cours', null],
        'profitability' => ['Rentabilité', 'finance.reports'],
        'receivables' => ['Créances clients', 'finance.reports'],
        'stock' => ['Niveau des stocks', 'stock.view'],
        'interventions' => ['Interventions et délais', null],
        'teams' => ['Performance des équipes', 'bi.teams'],
        'satisfaction' => ['Satisfaction client', null],
    ];

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $domain = '';

    #[Url]
    public string $currency = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('bi.view') ?? false;
    }

    public function mount(): void
    {
        $today = today(config('elecinfo.timezone'));
        $this->from = $this->validDate($this->from) ?? $today->copy()->startOfYear()->toDateString();
        $this->to = $this->validDate($this->to) ?? $today->toDateString();
    }

    private function validDate(string $d): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? $d : null;
    }

    /** Raccourcis de période. */
    public function preset(string $p): void
    {
        $t = today(config('elecinfo.timezone'));
        [$from, $to] = match ($p) {
            'month' => [$t->copy()->startOfMonth(), $t],
            'last_month' => [$t->copy()->subMonthNoOverflow()->startOfMonth(), $t->copy()->subMonthNoOverflow()->endOfMonth()],
            'last_year' => [$t->copy()->subYear()->startOfYear(), $t->copy()->subYear()->endOfYear()],
            '12m' => [$t->copy()->subMonthsNoOverflow(11)->startOfMonth(), $t],
            default => [$t->copy()->startOfYear(), $t],
        };
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    public function filters(): array
    {
        $from = $this->validDate($this->from) ?? today()->startOfYear()->toDateString();
        $to = $this->validDate($this->to) ?? today()->toDateString();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            'from' => $from, 'to' => $to,
            'domain' => array_key_exists($this->domain, (array) config('elecinfo.domains')) || array_key_exists($this->domain, Project::TYPES) ? $this->domain : null,
            'currency' => in_array($this->currency, ['USD', 'CDF'], true) ? $this->currency : null,
        ];
    }

    public static function canSee(string $section): bool
    {
        $perm = self::SECTIONS[$section][1] ?? null;

        return array_key_exists($section, self::SECTIONS) && ($perm === null || (auth()->user()?->can($perm) ?? false));
    }

    /** @return list<string> sections visibles pour l'utilisateur */
    public function sections(): array
    {
        return array_values(array_filter(array_keys(self::SECTIONS), fn ($s) => self::canSee($s)));
    }

    public function section(string $s, ?array $f = null): array
    {
        $f ??= $this->filters();

        return app(BiReports::class)->{$s}($f);
    }

    public function getData(): array
    {
        $f = $this->filters();
        $out = ['filters' => $f];
        foreach ($this->sections() as $s) {
            $out[$s] = $this->section($s, $f);
        }
        $out['charts'] = $this->charts($out);

        return $out;
    }

    /** Données des graphiques interactifs, construites à partir des sections calculées. */
    private function charts(array $d): array
    {
        $labels = array_map(fn ($ym) => DashboardMetrics::monthLabel($ym), BiReports::months($d['filters']['from'], $d['filters']['to']));
        $charts = [];
        foreach ($d['revenue'] ?? [] as $cur => $r) {
            $charts['revenue_'.$cur] = ['title' => "CA HT mensuel ($cur)", 'type' => 'bar', 'legend' => false, 'integers' => false, 'data' => ['labels' => $labels, 'datasets' => [[
                'label' => "CA HT ($cur)", 'data' => array_values($r['months']), 'backgroundColor' => ChartStyle::GREEN, 'borderRadius' => 6, 'maxBarThickness' => 26]]]];
        }
        if (isset($d['conversion'])) {
            $c = $d['conversion'];
            $charts['conversion'] = ['title' => 'Entonnoir de conversion', 'type' => 'bar', 'legend' => false, 'integers' => true, 'data' => ['labels' => ['Demandes reçues', 'Devis envoyés', 'Commandes'], 'datasets' => [[
                'label' => 'Demandes', 'data' => [$c['requests'], $c['quoted'], $c['won']], 'backgroundColor' => ChartStyle::colors(3), 'borderRadius' => 6, 'maxBarThickness' => 40]]]];
        }
        if (isset($d['interventions'])) {
            $m = $d['interventions']['months'];
            $charts['interventions'] = ['title' => 'Interventions par mois', 'type' => 'line', 'legend' => true, 'integers' => true, 'data' => ['labels' => $labels, 'datasets' => [
                ['label' => 'Ouvertes', 'data' => array_values($m['opened']), 'borderColor' => ChartStyle::AMBER, 'backgroundColor' => ChartStyle::alpha(ChartStyle::AMBER, .2), 'tension' => .3],
                ['label' => 'Résolues', 'data' => array_values($m['resolved']), 'borderColor' => ChartStyle::GREEN, 'backgroundColor' => ChartStyle::alpha(ChartStyle::GREEN, .2), 'tension' => .3],
            ]]];
        }
        if (isset($d['satisfaction'])) {
            $charts['satisfaction'] = ['title' => 'Note moyenne par mois (sur 5)', 'type' => 'line', 'legend' => false, 'integers' => false, 'data' => ['labels' => $labels, 'datasets' => [[
                'label' => 'Note moyenne', 'data' => array_values($d['satisfaction']['months']), 'borderColor' => ChartStyle::LEAF, 'backgroundColor' => ChartStyle::alpha(ChartStyle::LEAF, .2), 'spanGaps' => true, 'tension' => .3]]]];
        }
        if (isset($d['receivables'])) {
            foreach ($d['receivables']['totals'] as $cur => $t) {
                $charts['receivables_'.$cur] = ['title' => "Créances par ancienneté ($cur)", 'type' => 'bar', 'legend' => false, 'integers' => false, 'data' => ['labels' => array_values(FinanceReports::AGING_BUCKETS), 'datasets' => [[
                    'label' => "Reste à payer ($cur)", 'data' => [$t['0-30'], $t['31-60'], $t['61-90'], $t['90+']], 'backgroundColor' => [ChartStyle::LEAF, ChartStyle::AMBER, '#C97A00', '#D9534F'], 'borderRadius' => 6, 'maxBarThickness' => 40]]]];
            }
        }

        return $charts;
    }

    /** Lignes Excel d'une section : [en-têtes, lignes]. */
    public static function table(string $s, array $d): array
    {
        $dom = fn (?string $k) => $k === null || $k === 'none' ? 'Non renseigné' : (config("elecinfo.domains.$k.fr") ?? Project::TYPES[$k] ?? $k);

        return match ($s) {
            'revenue' => [['Devise', 'Mois / domaine', 'CA HT'], collect($d)->flatMap(fn ($r, $cur) => [
                ...collect($r['months'])->map(fn ($v, $ym) => [$cur, DashboardMetrics::monthLabel($ym), $v])->values(),
                ...collect($r['domains'])->map(fn ($v, $k) => [$cur, 'Domaine : '.$dom($k), $v])->values(),
                [$cur, 'Total période', $r['ht']], [$cur, 'Période précédente', $r['previous']], [$cur, 'Même période N-1', $r['last_year']],
            ])->all()],
            'crm' => [['Indicateur', 'Valeur'], [['Clients', $d['clients']], ['Prospects', $d['prospects']], ['Inactifs', $d['inactive']], ['Nouveaux comptes sur la période', $d['new']], ['dont prospects', $d['new_prospects']], ['Nouveaux comptes, période précédente', $d['new_previous']]]],
            'conversion' => [['Étape', 'Nombre', 'Taux'], [['Demandes reçues', $d['requests'], null], ['Demandes avec devis envoyé', $d['quoted'], $d['rate_quoted']], ['Demandes converties en commande', $d['won'], $d['rate_won']], ['Conversion globale', null, $d['rate_overall']]]],
            'projects' => [['Projet', 'Intitulé', 'Client', 'Fin prévue', 'Avancement physique %', 'Avancement financier %', 'En retard'], array_map(fn ($r) => [$r['code'], $r['title'], $r['client'], $r['end'], $r['physical'], $r['financial'], $r['late'] ? 'Oui' : 'Non'], $d['rows'])],
            'profitability' => [['Secteur / projet', 'Devise', 'Recettes HT', 'Coûts réels', 'Marge', 'Marge %'], [
                ...array_map(fn ($r) => ['Secteur : '.(Project::TYPES[$r['type']] ?? $r['type']).' ('.$r['projects'].' projet(s))', $r['currency'], $r['revenue'], $r['costs'], $r['margin'], $r['margin_pct']], $d['sectors']),
                ...array_map(fn ($r) => [$r['code'].' '.$r['name'], $r['currency'], $r['revenue'], $r['costs'], $r['margin'], $r['margin_pct']], $d['projects']),
            ]],
            'receivables' => [['Client', 'Devise', '0-30 j', '31-60 j', '61-90 j', '+90 j', 'Total'], array_map(fn ($r) => [$r['client'], $r['currency'], $r['0-30'], $r['31-60'], $r['61-90'], $r['90+'], $r['total']], $d['rows'])],
            'stock' => [['Article', 'Désignation', 'Disponible', 'Seuil', 'Unité'], [['Valeur du stock (USD)', null, $d['total_usd'], null, null], ...array_map(fn ($r) => [$r['sku'], $r['name'], $r['available'], $r['min'], $r['unit']], $d['low'])]],
            'interventions' => [['Indicateur', 'Valeur'], [['Ouvertes sur la période', $d['opened']], ['Résolues sur la période', $d['resolved']], ['En cours (stock)', $d['backlog']], ['Délai moyen de résolution (h)', $d['avg_hours']], ['Délai moyen, période précédente (h)', $d['avg_hours_previous']], ['Respect du délai cible %', $d['sla']]]],
            'teams' => [['Technicien', 'Interventions résolues', 'Délai moyen (h)', 'Respect du délai cible %', 'Note moyenne'], array_map(fn ($r) => [$r['name'], $r['resolved'], $r['avg_hours'], $r['sla'], $r['rating']], $d)],
            'satisfaction' => [['Indicateur', 'Valeur'], [['Évaluations reçues', $d['count']], ['Note moyenne /5', $d['average']], ['Période précédente /5', $d['previous']], ...collect($d['distribution'])->map(fn ($n, $k) => ["Notes $k/5", $n])->values()->all(), ...collect($d['months'])->map(fn ($v, $ym) => ['Moyenne '.DashboardMetrics::monthLabel($ym), $v])->values()->all()]],
        };
    }

    public function export(string $section, string $format = 'xlsx')
    {
        abort_unless($section === 'all' ? $format === 'pdf' : self::canSee($section), 403);
        $f = $this->filters();
        $suffix = $f['from'].'_'.$f['to'];
        Audit::log($format === 'pdf' ? 'export.pdf' : 'export.excel', null, ['list' => 'Tableau de bord direction : '.$section, 'filters' => $f]);

        if ($format === 'pdf') {
            $sections = $section === 'all' ? $this->sections() : [$section];
            $data = collect($sections)->mapWithKeys(fn ($s) => [$s => self::table($s, $this->section($s, $f))])->all();
            $pdf = BrandedPdf::render('pdf.bi-report', ['filters' => $f, 'tables' => $data, 'titles' => array_map(fn ($s) => $s[0], self::SECTIONS)]);

            return response()->streamDownload(fn () => print ($pdf), "tableau-de-bord-{$section}_{$suffix}.pdf", ['Content-Type' => 'application/pdf']);
        }
        [$headers, $rows] = self::table($section, $this->section($section, $f));

        return Xlsx::download("tableau-de-bord-{$section}_{$suffix}.xlsx", $headers, $rows);
    }
}
