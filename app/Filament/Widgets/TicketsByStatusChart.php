<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\TicketResource;
use App\Filament\Support\ChartStyle;
use App\Models\Ticket;
use App\Services\DashboardMetrics;
use Filament\Widgets\ChartWidget;

/** Interventions en cours par statut (le technicien ne voit que les siennes). */
class TicketsByStatusChart extends ChartWidget
{
    protected static ?int $sort = 8;

    protected ?string $heading = 'Interventions en cours';

    protected ?string $description = 'Répartition par statut.';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '260px';

    protected ?string $emptyStateHeading = 'Aucune intervention en cours';

    public static function canView(): bool
    {
        return auth()->user()?->can('tickets.view') ?? false;
    }

    protected function getData(): array
    {
        $counts = TicketResource::getEloquentQuery()->without(['client', 'technicians'])->toBase()->reorder()
            ->whereNotIn('status', DashboardMetrics::CLOSED_TICKETS)->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status');
        if ($counts->isEmpty()) {
            return [];
        }
        $statuses = array_intersect_key(Ticket::STATUSES, $counts->all());
        $colors = ['new' => '#F2A007', 'planned' => '#3F7F99', 'en_route' => '#5FB37A', 'in_progress' => '#0B5E33', 'on_hold' => '#A3B8AE'];

        return [
            'labels' => array_values($statuses),
            'datasets' => [[
                'label' => 'Interventions',
                'data' => array_map(fn ($k) => (int) $counts[$k], array_keys($statuses)),
                'backgroundColor' => array_map(fn ($k) => $colors[$k] ?? '#5B7A86', array_keys($statuses)),
                'borderWidth' => 0,
                'hoverOffset' => 6,
            ]],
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
