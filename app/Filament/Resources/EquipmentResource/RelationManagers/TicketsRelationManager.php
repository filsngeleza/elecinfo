<?php

namespace App\Filament\Resources\EquipmentResource\RelationManagers;

use App\Filament\Resources\TicketResource;
use App\Models\Ticket;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Ordres de travail (interventions M04) de l'équipement. */
class TicketsRelationManager extends EquipmentRelationManager
{
    protected static string $relationship = 'tickets';

    protected static ?string $title = 'Ordres de travail';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $tz = config('elecinfo.timezone');

        return $table->columns([
            TextColumn::make('reference')->label('Référence')->url(fn ($record) => TicketResource::getUrl('view', ['record' => $record])),
            TextColumn::make('type')->label('Type')->formatStateUsing(fn ($state) => Ticket::TYPES[$state] ?? $state),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Ticket::STATUSES[$state] ?? $state),
            TextColumn::make('created_at')->label('Signalé le')->dateTime('d/m/Y H:i', $tz),
            TextColumn::make('arrived_at')->label('Arrivée')->dateTime('d/m/Y H:i', $tz)->placeholder('—'),
            IconColumn::make('sla_breached')->label('SLA dépassé')->boolean()->trueColor('danger'),
        ])->defaultSort('created_at', 'desc');
    }
}
