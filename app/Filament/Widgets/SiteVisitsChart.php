<?php

namespace App\Filament\Widgets;

use App\Filament\Support\ChartStyle;
use App\Services\DashboardMetrics;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

/** Fréquentation quotidienne du site public (mesure interne sans cookie). */
class SiteVisitsChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'Fréquentation du site';

    protected ?string $description = 'Visites et pages vues par jour (heure de Kinshasa).';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '260px';

    public ?string $filter = '30';

    protected ?string $emptyStateHeading = 'Aucune visite enregistrée';

    public static function canView(): bool
    {
        return auth()->user()?->can('stats.view') ?? false;
    }

    protected function getFilters(): ?array
    {
        return ['7' => '7 jours', '30' => '30 jours', '90' => '90 jours'];
    }

    protected function getData(): array
    {
        $days = in_array((int) $this->filter, [7, 30, 90], true) ? (int) $this->filter : 30;
        $to = DashboardMetrics::now()->startOfDay();
        $from = $to->copy()->subDays($days - 1);
        $rows = DB::table('site_stats')->where('dimension', 'page')->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->groupBy('day')->selectRaw('day, sum(views) as views, sum(entries) as entries')->get()->keyBy(fn ($r) => substr((string) $r->day, 0, 10));
        if ($rows->isEmpty()) {
            return [];
        }

        $labels = $views = $entries = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $labels[] = $d->format('d/m');
            $views[] = (int) ($rows[$d->toDateString()]->views ?? 0);
            $entries[] = (int) ($rows[$d->toDateString()]->entries ?? 0);
        }

        return [
            'labels' => $labels,
            'datasets' => [
                ['label' => 'Visites', 'data' => $entries, 'borderColor' => ChartStyle::GREEN, 'backgroundColor' => ChartStyle::alpha(ChartStyle::GREEN, 0.12), 'fill' => true, 'tension' => 0.35, 'pointRadius' => 0, 'borderWidth' => 2],
                ['label' => 'Pages vues', 'data' => $views, 'borderColor' => ChartStyle::AMBER, 'backgroundColor' => 'transparent', 'tension' => 0.35, 'pointRadius' => 0, 'borderWidth' => 2, 'borderDash' => [4, 3]],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): array
    {
        return ChartStyle::axes(legend: true);
    }
}
