<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\TicketResource;
use App\Models\Ticket;
use App\Services\DashboardMetrics;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** Interventions ouvertes : les plus urgentes d'abord (en retard, puis par échéance). */
class UpcomingTickets extends TableWidget
{
    protected static ?int $sort = 10;

    protected static ?string $heading = 'Interventions à suivre';

    public static function canView(): bool
    {
        return auth()->user()?->can('tickets.view') ?? false;
    }

    public static function query(): Builder
    {
        return TicketResource::getEloquentQuery()->whereNotIn('status', DashboardMetrics::CLOSED_TICKETS)
            ->orderByRaw('case when due_at is null then 1 else 0 end')->orderBy('due_at')->orderBy('scheduled_at');
    }

    public function table(Table $table): Table
    {
        $tz = DashboardMetrics::tz();

        return $table
            ->query(fn () => static::query())
            ->defaultPaginationPageOption(5)
            ->paginated([5])
            ->columns([
                TextColumn::make('reference')->label('Intervention')->weight('medium')
                    ->description(fn (Ticket $r) => str($r->title)->limit(28)),
                TextColumn::make('priority')->label('Priorité')->badge()->formatStateUsing(fn ($state) => Ticket::PRIORITIES[$state] ?? $state)
                    ->color(fn ($state) => ['urgent' => 'danger', 'high' => 'warning'][$state] ?? 'gray'),
                TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Ticket::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => TicketResource::statusColor($state)),
                TextColumn::make('due_at')->label('Échéance')->dateTime('d/m H:i', $tz)->placeholder('—')
                    ->color(fn (Ticket $r) => $r->isOverdue() ? 'danger' : null)->description(fn (Ticket $r) => $r->isOverdue() ? 'En retard' : null),
            ])
            ->recordUrl(fn (Ticket $record) => TicketResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Aucune intervention en cours')
            ->emptyStateIcon('heroicon-o-wrench-screwdriver');
    }
}
