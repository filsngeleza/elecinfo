<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\QuoteRequestResource;
use App\Models\QuoteRequest;
use App\Services\DashboardMetrics;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Dernières demandes de devis encore ouvertes. */
class LatestQuoteRequests extends TableWidget
{
    protected static ?int $sort = 9;

    protected static ?string $heading = 'Dernières demandes de devis';

    public static function canView(): bool
    {
        return auth()->user()?->can('quote_requests.view') ?? false;
    }

    public function table(Table $table): Table
    {
        $domains = collect(config('elecinfo.domains'))->map(fn ($d) => $d['short']['fr'] ?? $d['fr']);

        return $table
            ->query(fn () => QuoteRequestResource::getEloquentQuery()->whereIn('status', ['new', 'qualified', 'visit_scheduled'])->latest())
            ->defaultPaginationPageOption(5)
            ->paginated([5])
            ->columns([
                TextColumn::make('reference')->label('Demande')->weight('medium')
                    ->description(fn (QuoteRequest $r) => str($r->client?->name)->limit(26).' · '.($domains[$r->domain] ?? $r->domain)),
                TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => QuoteRequest::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['new' => 'danger', 'qualified' => 'warning', 'visit_scheduled' => 'info'][$state] ?? 'gray'),
                TextColumn::make('created_at')->label('Reçue')->since(DashboardMetrics::tz())->dateTimeTooltip('d/m/Y H:i', DashboardMetrics::tz()),
            ])
            ->recordUrl(fn (QuoteRequest $record) => QuoteRequestResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Aucune demande en attente')
            ->emptyStateDescription('Toutes les demandes ont été traitées.')
            ->emptyStateIcon('heroicon-o-inbox');
    }
}
