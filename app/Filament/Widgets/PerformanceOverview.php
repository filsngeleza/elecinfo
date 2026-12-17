<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\SiteStatistics;
use App\Filament\Resources\QuoteRequestResource;
use App\Filament\Resources\QuoteResource;
use App\Filament\Resources\TicketResource;
use App\Services\DashboardMetrics;
use App\Services\VisitStats;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Indicateurs de performance du cahier des charges, limités aux données que la personne peut consulter. */
class PerformanceOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Indicateurs clés';

    protected ?string $description = 'Évolution de l\'activité, comparée à la période précédente.';

    protected int|array|null $columns = ['md' => 2, 'xl' => 4];

    public static function canView(): bool
    {
        $u = auth()->user();

        return $u && ($u->can('quote_requests.view') || $u->can('quotes.view') || $u->can('tickets.view') || $u->can('stats.view'));
    }

    protected function getStats(): array
    {
        $u = auth()->user();
        $m = app(DashboardMetrics::class);
        $stats = [];

        if ($u->can('quote_requests.view')) {
            $q = QuoteRequestResource::getEloquentQuery();
            ['current' => $cur, 'previous' => $prev] = $m->monthToDate($q);
            $stats[] = $this->withTrend(Stat::make('Demandes de devis ce mois', $cur), DashboardMetrics::trend($cur, $prev), 'vs même période du mois dernier')
                ->chart(array_values($m->weekly($q)))
                ->url(QuoteRequestResource::getUrl('index'));
        }
        if ($u->can('quotes.view')) {
            $rate = $m->quoteConversion(QuoteResource::getEloquentQuery());
            $stats[] = Stat::make('Conversion des devis', DashboardMetrics::percent($rate))
                ->description($rate === null ? 'Aucun devis conclu sur 90 jours' : 'Devis acceptés sur 90 jours')
                ->descriptionIcon('heroicon-m-trophy')
                ->color($rate === null ? 'gray' : ($rate >= 30 ? 'success' : 'warning'))
                ->url(QuoteResource::getUrl('index'));
        }
        if ($u->can('tickets.view')) {
            $sla = $m->ticketSla(TicketResource::getEloquentQuery());
            $stats[] = Stat::make('Délais d\'intervention respectés', DashboardMetrics::percent($sla))
                ->description($sla === null ? 'Aucune intervention résolue sur 30 jours' : 'Objectif 95 %, 30 derniers jours')
                ->descriptionIcon('heroicon-m-clock')
                ->color($sla === null ? 'gray' : ($sla >= 95 ? 'success' : ($sla >= 80 ? 'warning' : 'danger')))
                ->url(TicketResource::getUrl('index'));
        }
        if ($u->can('stats.view')) {
            $s = app(VisitStats::class)->summary(30);
            $stats[] = $this->withTrend(Stat::make('Visites du site (30 j)', number_format($s['entries'], 0, ',', "\u{202F}")), DashboardMetrics::trend($s['entries'], $s['prev_entries']), 'vs 30 jours précédents')
                ->chart(array_values($s['series']))
                ->url(SiteStatistics::getUrl());
        }

        return $stats;
    }

    private function withTrend(Stat $stat, ?int $trend, string $suffix): Stat
    {
        if ($trend === null) {
            return $stat->description('Pas de comparaison possible')->descriptionIcon('heroicon-m-minus')->color('gray');
        }

        return $stat->description(($trend >= 0 ? '+' : '').$trend.' % '.$suffix)
            ->descriptionIcon($trend >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            ->color($trend >= 0 ? 'success' : 'danger');
    }
}
