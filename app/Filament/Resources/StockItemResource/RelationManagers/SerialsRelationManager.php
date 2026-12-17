<?php

namespace App\Filament\Resources\StockItemResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Numéros de série de l'article (uniques), en stock ou sortis. */
class SerialsRelationManager extends RelationManager
{
    protected static string $relationship = 'serials';

    protected static ?string $title = 'Numéros de série';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord->serial_tracked && auth()->user()->can('stock.view');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('location.warehouse'))->recordTitleAttribute('serial')->columns([
            TextColumn::make('serial')->label('N° de série')->searchable(),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => $state === 'in_stock' ? 'En stock' : 'Sorti')->color(fn ($state) => $state === 'in_stock' ? 'success' : 'gray'),
            TextColumn::make('location')->label('Emplacement')->state(fn ($record) => $record->location?->label())->placeholder('—'),
            TextColumn::make('updated_at')->label('Dernier mouvement')->dateTime('d/m/Y', config('elecinfo.timezone')),
        ])->filters([SelectFilter::make('status')->label('Statut')->options(['in_stock' => 'En stock', 'out' => 'Sorti'])]);
    }
}
