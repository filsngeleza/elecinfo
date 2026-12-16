<?php

namespace App\Filament\Resources\ClientResource\RelationManagers;

use App\Filament\Resources\TicketResource;
use App\Models\Ticket;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class TicketsRelationManager extends RelationManager
{
    protected static string $relationship = 'tickets';

    protected static ?string $title = 'Interventions';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('tickets.view_all');
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('reference')->label('Référence'),
            TextColumn::make('title')->label('Objet'),
            TextColumn::make('priority')->label('Priorité')->formatStateUsing(fn ($state) => Ticket::PRIORITIES[$state] ?? $state),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Ticket::STATUSES[$state] ?? $state),
            TextColumn::make('scheduled_at')->label('Prévue le')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->placeholder('—'),
        ])->defaultSort('created_at', 'desc')
            ->recordUrl(fn ($record) => TicketResource::getUrl('view', ['record' => $record]));
    }
}
