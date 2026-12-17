<?php

namespace App\Filament\Pages;

use App\Models\StockItem;
use App\Services\Audit;
use App\Services\StockService;
use App\Support\Xlsx;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/** Valorisation du stock au coût moyen pondéré, à une date, en USD et en CDF (M07). */
class StockValuation extends Page
{
    protected string $view = 'filament.pages.stock-valuation';

    protected static string|\UnitEnum|null $navigationGroup = 'Stocks';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Valorisation';

    protected static ?string $title = 'Valorisation du stock';

    protected static ?string $slug = 'stocks/valorisation';

    protected static ?int $navigationSort = 5;

    #[Url]
    public ?string $date = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('stock.view') ?? false;
    }

    public function at(): Carbon
    {
        try {
            return $this->date ? Carbon::createFromFormat('Y-m-d', $this->date, config('elecinfo.timezone'))->startOfDay() : today(config('elecinfo.timezone'));
        } catch (\Throwable) {
            return today(config('elecinfo.timezone'));
        }
    }

    public function valuation(): array
    {
        return app(StockService::class)->valuation($this->at());
    }

    public function export()
    {
        $v = $this->valuation();
        Audit::log('export.excel', null, ['list' => 'Valorisation du stock', 'date' => $v['date']->toDateString()]);

        return Xlsx::download('valorisation_stock_'.$v['date']->format('Y-m-d').'.xlsx',
            ['Référence', 'Article', 'Catégorie', 'Quantité', 'CMP (USD)', 'Valeur (USD)'],
            collect($v['rows'])->map(fn ($r) => [$r['item']->sku, $r['item']->name, StockItem::CATEGORIES[$r['item']->category] ?? $r['item']->category, $r['qty'], $r['avg_cost'], $r['value']])
                ->push([])->push(['Total', '', '', '', '', $v['total_usd']])
                ->push(['Taux CDF/USD', $v['rate'] ?? 'non saisi', '', '', 'Total (CDF)', $v['total_cdf'] ?? '']));
    }
}
