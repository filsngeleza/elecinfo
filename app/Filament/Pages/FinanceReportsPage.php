<?php

namespace App\Filament\Pages;

use App\Models\Expense;
use App\Models\Payment;
use App\Services\Audit;
use App\Services\FinanceReports;
use App\Services\PaymentService;
use App\Support\Xlsx;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

/** Rapports financiers (M08) : CA, encaissements, créances, dépenses, rentabilité des projets. */
class FinanceReportsPage extends Page
{
    protected string $view = 'filament.pages.finance-reports';

    protected static string|\UnitEnum|null $navigationGroup = 'Finance';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $navigationLabel = 'Rapports financiers';

    protected static ?string $title = 'Rapports financiers';

    protected static ?string $slug = 'finance/rapports';

    protected static ?int $navigationSort = 5;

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
        return auth()->user()?->can('finance.reports') ?? false;
    }

    public function mount(): void
    {
        $today = today(config('elecinfo.timezone'));
        $this->from = $this->validDate($this->from) ?? $today->copy()->startOfMonth()->toDateString();
        $this->to = $this->validDate($this->to) ?? $today->toDateString();
    }

    private function validDate(string $d): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? $d : null;
    }

    /** Filtres nettoyés : dates valides, domaine et devise connus. */
    public function filters(): array
    {
        $from = $this->validDate($this->from) ?? today()->startOfMonth()->toDateString();
        $to = $this->validDate($this->to) ?? today()->toDateString();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            'from' => $from,
            'to' => $to,
            'domain' => array_key_exists($this->domain, (array) config('elecinfo.domains')) ? $this->domain : null,
            'currency' => in_array($this->currency, ['USD', 'CDF'], true) ? $this->currency : null,
        ];
    }

    public function getData(): array
    {
        $f = $this->filters();
        $r = app(FinanceReports::class);

        return [
            'filters' => $f,
            'revenue' => $r->revenue($f['from'], $f['to'], $f['domain'], $f['currency']),
            'collections' => $r->collections($f['from'], $f['to'], $f['currency']),
            'auto' => app(PaymentService::class)->autoMatchRate($f['from'], $f['to']),
            'aging' => $r->aging($f['to'], $f['domain'], $f['currency']),
            'expenses' => $r->expenses($f['from'], $f['to'], $f['domain'], $f['currency']),
            'margins' => $r->projectMargins(),
        ];
    }

    public function export(string $report)
    {
        $d = $this->getData();
        $f = $d['filters'];
        $suffix = $f['from'].'_'.$f['to'];
        Audit::log('export.excel', null, ['list' => 'Rapport financier '.$report, 'filters' => $f]);

        return match ($report) {
            'revenue' => Xlsx::download("chiffre-affaires_{$suffix}.xlsx", ['Devise', 'CA HT', 'TVA', 'CA TTC', 'Factures', 'Avoirs'],
                collect($d['revenue'])->map(fn ($v, $c) => [$c, $v['ht'], $v['tax'], $v['ttc'], $v['count'], $v['credit_notes']])->values()),
            'collections' => Xlsx::download("encaissements_{$suffix}.xlsx", ['Devise', 'Mode', 'Montant', 'Nombre'],
                collect($d['collections'])->flatMap(fn ($methods, $c) => collect($methods)->map(fn ($v, $m) => [$c, Payment::METHODS[$m] ?? $m, $v['total'], $v['count']])->values())),
            'aging' => Xlsx::download("balance-agee_{$f['to']}.xlsx", ['Client', 'Devise', '0-30 j', '31-60 j', '61-90 j', '+90 j', 'Total'],
                collect($d['aging']['rows'])->map(fn ($r) => [$r['client'], $r['currency'], $r['0-30'], $r['31-60'], $r['61-90'], $r['90+'], $r['total']])),
            'expenses' => Xlsx::download("depenses_{$suffix}.xlsx", ['Devise', 'Catégorie', 'Montant'],
                collect($d['expenses']['by_currency'])->flatMap(fn ($v, $c) => collect($v['categories'])->map(fn ($amt, $cat) => [$c, Expense::CATEGORIES[$cat] ?? $cat, $amt])->values())),
            'margins' => Xlsx::download('rentabilite-projets.xlsx', ['Projet', 'Intitulé', 'Devise', 'Recettes HT', 'Coûts réels', 'Marge', 'Marge %'],
                $d['margins']->map(fn ($m) => [$m['code'], $m['name'], $m['currency'], $m['revenue'], $m['costs'], $m['margin'], $m['margin_pct']])),
            default => null,
        };
    }
}
