<?php

namespace App\Filament\Resources\TicketResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Pointages du portail technicien (début et fin de mission), chiffrés au coût horaire des Paramètres. */
class TimeEntriesRelationManager extends RelationManager
{
    protected static string $relationship = 'timeEntries';

    protected static ?string $title = 'Heures';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $tz = config('elecinfo.timezone');

        return $table->columns([
            TextColumn::make('user.name')->label('Technicien'),
            TextColumn::make('started_at')->label('Début')->dateTime('d/m/Y H:i', $tz),
            TextColumn::make('ended_at')->label('Fin')->dateTime('d/m/Y H:i', $tz)->placeholder('En cours'),
            TextColumn::make('minutes')->label('Durée')->formatStateUsing(fn ($state) => $state ? intdiv($state, 60).' h '.str_pad((string) ($state % 60), 2, '0', STR_PAD_LEFT) : '—'),
            TextColumn::make('cost')->label('Coût')->formatStateUsing(fn ($state) => $state !== null ? money($state, 'USD', 'fr') : 'Non chiffré'),
        ])->defaultSort('started_at', 'desc');
    }
}
