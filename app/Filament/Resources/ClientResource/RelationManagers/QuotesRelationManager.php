<?php

namespace App\Filament\Resources\ClientResource\RelationManagers;

use App\Filament\Resources\QuoteResource;
use App\Models\Quote;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class QuotesRelationManager extends RelationManager
{
    protected static string $relationship = 'quotes';

    protected static ?string $title = 'Devis';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('quotes.view');
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('number')->label('Numéro')->state(fn ($record) => $record->displayNumber()),
            TextColumn::make('title')->label('Objet'),
            TextColumn::make('total')->label('Total TTC')->formatStateUsing(fn ($state, $record) => money($state, $record->currency)),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Quote::STATUSES[$state] ?? $state),
        ])->defaultSort('created_at', 'desc')
            ->recordUrl(fn ($record) => QuoteResource::getUrl('view', ['record' => $record]));
    }
}
