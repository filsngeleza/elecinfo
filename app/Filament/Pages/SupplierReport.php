<?php

namespace App\Filament\Pages;

use App\Models\Supplier;
use App\Services\Audit;
use App\Services\SupplierService;
use App\Support\Xlsx;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/** Achats par fournisseur sur une période, livraison à l'heure et note moyenne (M15). */
class SupplierReport extends Page
{
    protected string $view = 'filament.pages.supplier-report';

    protected static string|\UnitEnum|null $navigationGroup = 'Achats';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-bar';

    protected static ?string $navigationLabel = 'Suivi des fournisseurs';

    protected static ?string $title = 'Achats et performance des fournisseurs';

    protected static ?string $slug = 'achats/fournisseurs';

    protected static ?int $navigationSort = 5;

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('stock.view') ?? false;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public function period(): array
    {
        $tz = config('elecinfo.timezone');
        $parse = fn (?string $d, Carbon $default) => rescue(fn () => $d ? Carbon::createFromFormat('Y-m-d', $d, $tz) : $default, $default, false);

        return [$parse($this->from, now($tz)->startOfYear())->startOfDay(), $parse($this->to, now($tz))->endOfDay()];
    }

    public function rows(): array
    {
        [$from, $to] = $this->period();
        $svc = app(SupplierService::class);

        return Supplier::query()->orderBy('name')->get()->map(fn (Supplier $s) => [
            'supplier' => $s, ...$svc->purchased($s, $from, $to), 'delivery' => $svc->delivery($s), 'rating' => $svc->averageRating($s),
        ])->filter(fn ($r) => $r['orders'] > 0 || $r['rating']['count'] > 0 || $r['supplier']->active)->sortByDesc('total_usd')->values()->all();
    }

    public function export()
    {
        [$from, $to] = $this->period();
        Audit::log('export.excel', null, ['list' => 'Achats par fournisseur', 'from' => $from->toDateString(), 'to' => $to->toDateString()]);

        return Xlsx::download('achats_fournisseurs_'.$from->format('Y-m-d').'_'.$to->format('Y-m-d').'.xlsx',
            ['Fournisseur', 'Commandes', 'Total acheté (USD)', 'Livraison à l\'heure (%)', 'Commandes mesurées', 'Note moyenne (/5)', 'Évaluations'],
            collect($this->rows())->map(fn ($r) => [$r['supplier']->name, $r['orders'], $r['total_usd'], $r['delivery']['rate'] ?? '', $r['delivery']['measured'], $r['rating']['overall'] ?? '', $r['rating']['count']]));
    }
}
