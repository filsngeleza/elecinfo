<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Support\ChartStyle;
use App\Services\DashboardMetrics;
use Filament\Widgets\ChartWidget;

/** Demandes de devis reçues et gagnées par mois (KPI « demandes de devis reçues par mois »). */
class QuoteRequestsChart extends ChartWidget
{
    protected static ?int $sort = 5;

    protected ?string $heading = 'Demandes de devis';

    protected ?string $description = 'Reçues et gagnées par mois, sur 12 mois.';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        return auth()->user()?->can('quote_requests.view') ?? false;
    }

    protected function getData(): array
    {
        $m = app(DashboardMetrics::class);
        $received = $m->monthly(QuoteRequestResource::getEloquentQuery());
        $won = $m->monthly(QuoteRequestResource::getEloquentQuery()->where('status', 'won'));

        return [
            'labels' => array_map([DashboardMetrics::class, 'monthLabel'], array_keys($received)),
            'datasets' => [
                ['label' => 'Reçues', 'data' => array_values($received), 'backgroundColor' => ChartStyle::GREEN, 'borderRadius' => 6, 'maxBarThickness' => 28],
                ['label' => 'Gagnées', 'data' => array_values($won), 'backgroundColor' => ChartStyle::AMBER, 'borderRadius' => 6, 'maxBarThickness' => 28],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return ChartStyle::axes(legend: true);
    }
}
