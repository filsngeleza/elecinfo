<?php

namespace App\Filament\Resources\StockItemResource\RelationManagers;

use App\Models\StockMovement;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Historique des mouvements de l'article (lecture seule : un mouvement ne se modifie pas). */
class MovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'movements';

    protected static ?string $title = 'Mouvements';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('stock.view');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['location.warehouse', 'user', 'source']))->columns([
            TextColumn::make('moved_at')->label('Date')->dateTime('d/m/Y H:i', config('elecinfo.timezone')),
            TextColumn::make('direction')->label('Sens')->badge()->formatStateUsing(fn ($state) => $state === 'in' ? 'Entrée' : 'Sortie')->color(fn ($state) => $state === 'in' ? 'success' : 'danger'),
            TextColumn::make('quantity')->label('Qté')->formatStateUsing(fn ($state) => num((float) $state, fmod((float) $state, 1) ? 2 : 0, 'fr'))->alignEnd(),
            TextColumn::make('location')->label('Emplacement')->state(fn (StockMovement $record) => $record->location->label()),
            TextColumn::make('reason')->label('Motif')->formatStateUsing(fn ($state) => StockMovement::REASONS[$state] ?? $state)
                ->description(fn (StockMovement $record) => $record->sourceLabel()),
            TextColumn::make('serials')->label('N° de série')->formatStateUsing(fn ($state) => is_array($state) ? implode(', ', $state) : $state)->placeholder('—')->toggleable(),
            TextColumn::make('unit_cost')->label('Coût unit.')->formatStateUsing(fn ($state) => money((float) $state, 'USD', 'fr'))->alignEnd(),
            TextColumn::make('qty_after')->label('Stock après')->formatStateUsing(fn ($state) => num((float) $state, fmod((float) $state, 1) ? 2 : 0, 'fr'))->alignEnd(),
            TextColumn::make('user.name')->label('Par')->placeholder('Automatique'),
            TextColumn::make('notes')->label('Note')->limit(40)->placeholder('—')->toggleable(),
        ])->filters([
            SelectFilter::make('reason')->label('Motif')->options(StockMovement::REASONS),
        ]);
    }
}
