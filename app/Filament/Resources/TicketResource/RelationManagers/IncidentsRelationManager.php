<?php

namespace App\Filament\Resources\TicketResource\RelationManagers;

use App\Filament\Resources\IncidentResource;
use App\Models\Incident;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class IncidentsRelationManager extends RelationManager
{
    protected static string $relationship = 'incidents';

    protected static ?string $title = 'Incidents';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('reference')->label('Réf.')->url(fn ($record) => IncidentResource::getUrl('view', ['record' => $record])),
            TextColumn::make('type')->label('Type')->badge()->formatStateUsing(fn ($state) => Incident::TYPES[$state] ?? $state)->color(fn ($state) => $state === 'safety' ? 'danger' : 'warning'),
            TextColumn::make('description')->label('Description')->limit(80),
            TextColumn::make('status')->label('Statut')->formatStateUsing(fn ($state) => Incident::STATUSES[$state] ?? $state),
        ]);
    }
}
