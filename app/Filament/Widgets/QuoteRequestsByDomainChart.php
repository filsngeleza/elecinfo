<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Support\ChartStyle;
use Filament\Widgets\ChartWidget;

/** Répartition des demandes de devis par domaine d'activité sur 12 mois. */
class QuoteRequestsByDomainChart extends ChartWidget
{
    protected static ?int $sort = 6;

    protected ?string $heading = 'Demandes par domaine';

    protected ?string $description = '12 derniers mois.';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '260px';

    protected ?string $emptyStateHeading = 'Aucune demande sur 12 mois';

    public static function canView(): bool
    {
        return auth()->user()?->can('quote_requests.view') ?? false;
    }

    protected function getData(): array
    {
        $counts = QuoteRequestResource::getEloquentQuery()->without('client')->where('created_at', '>=', now()->subMonths(12))
            ->toBase()->reorder()->groupBy('domain')->selectRaw('domain, count(*) as n')->orderByDesc('n')->pluck('n', 'domain');
        if ($counts->isEmpty()) {
            return [];
        }
        $short = collect(config('elecinfo.domains'))->map(fn ($d) => $d['short']['fr'] ?? $d['fr']);

        return [
            'labels' => $counts->keys()->map(fn ($k) => $short[$k] ?? $k)->all(),
            'datasets' => [['label' => 'Demandes', 'data' => $counts->values()->map(fn ($v) => (int) $v)->all(), 'backgroundColor' => ChartStyle::colors($counts->count()), 'borderWidth' => 0, 'hoverOffset' => 6]],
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
