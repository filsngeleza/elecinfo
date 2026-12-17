<?php

namespace App\Filament\Widgets;

use App\Filament\Support\ChartStyle;
use App\Services\VisitStats;
use Filament\Widgets\ChartWidget;

/** D'où viennent les visiteurs : moteurs de recherche, réseaux sociaux, accès direct (30 jours). */
class TrafficSourcesChart extends ChartWidget
{
    protected static ?int $sort = 4;

    protected ?string $heading = 'Origine des visites';

    protected ?string $description = '30 derniers jours.';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '260px';

    protected ?string $emptyStateHeading = 'Aucune visite enregistrée';

    public static function canView(): bool
    {
        return auth()->user()?->can('stats.view') ?? false;
    }

    protected function getData(): array
    {
        $sources = collect(app(VisitStats::class)->summary(30)['sources'])->filter(fn ($r) => $r['entries'] > 0)->values();
        if ($sources->isEmpty()) {
            return [];
        }
        // Au-delà de six sources, le reste est regroupé pour garder un graphique lisible.
        $top = $sources->take(6);
        $rest = $sources->slice(6)->sum('entries');
        $labels = $top->pluck('value')->all();
        $data = $top->pluck('entries')->map(fn ($v) => (int) $v)->all();
        if ($rest > 0) {
            $labels[] = 'Autres';
            $data[] = (int) $rest;
        }

        return [
            'labels' => $labels,
            'datasets' => [['label' => 'Visites', 'data' => $data, 'backgroundColor' => ChartStyle::colors(count($data)), 'borderWidth' => 0, 'hoverOffset' => 6]],
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getOptions(): array
    {
        return ChartStyle::doughnut();
    }
}
