<?php

namespace App\Filament\Resources\StockItemResource\RelationManagers;

use App\Filament\Resources\InvoiceResource;
use App\Models\StockReservation;
use App\Services\StockService;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Réservations pour projets et interventions ; une sortie pour le même dossier consomme la réservation. */
class ReservationsRelationManager extends RelationManager
{
    protected static string $relationship = 'reservations';

    protected static ?string $title = 'Réservations';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('stock.view');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['reservable', 'user'])->latest())->columns([
            TextColumn::make('created_at')->label('Date')->dateTime('d/m/Y', config('elecinfo.timezone')),
            TextColumn::make('reservable')->label('Pour')->state(fn (StockReservation $record) => $record->reservableLabel()),
            TextColumn::make('quantity')->label('Réservé')->formatStateUsing(fn ($state) => num((float) $state, 2, 'fr'))->alignEnd(),
            TextColumn::make('consumed')->label('Consommé')->formatStateUsing(fn ($state) => num((float) $state, 2, 'fr'))->alignEnd(),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => StockReservation::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['active' => 'warning', 'consumed' => 'success', 'released' => 'gray'][$state] ?? 'gray'),
            TextColumn::make('user.name')->label('Par')->placeholder('—'),
            TextColumn::make('notes')->label('Note')->placeholder('—')->limit(40),
        ])->filters([
            SelectFilter::make('status')->label('Statut')->options(StockReservation::STATUSES)->default('active'),
        ])->recordActions([
            Action::make('release')->label('Libérer')->icon('heroicon-o-lock-open')->color('gray')->requiresConfirmation()
                ->visible(fn (StockReservation $record) => $record->status === 'active' && auth()->user()->can('stock.reserve'))
                ->action(fn (StockReservation $record) => InvoiceResource::run(fn () => app(StockService::class)->release($record, auth()->user()), 'Réservation libérée.')),
        ]);
    }
}
