<?php

namespace App\Filament\Resources\EquipmentResource\RelationManagers;

use App\Models\EquipmentFailure;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Historique des pannes et de leurs causes (base des MTBF, MTTR et disponibilité). */
class FailuresRelationManager extends EquipmentRelationManager
{
    protected static string $relationship = 'failures';

    protected static ?string $title = 'Pannes';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DateTimePicker::make('failed_at')->label('Panne le')->native(false)->required()->timezone(config('elecinfo.timezone')),
            DateTimePicker::make('restored_at')->label('Remise en service le')->native(false)->timezone(config('elecinfo.timezone'))->after('failed_at'),
            Select::make('cause')->label('Cause')->options(EquipmentFailure::CAUSES),
            Textarea::make('description')->label('Description')->rows(2)->columnSpanFull(),
        ])->columns(3);
    }

    public function table(Table $table): Table
    {
        $tz = config('elecinfo.timezone');

        return $table->columns([
            TextColumn::make('failed_at')->label('Panne le')->dateTime('d/m/Y H:i', $tz),
            TextColumn::make('restored_at')->label('Remise en service')->dateTime('d/m/Y H:i', $tz)->placeholder('En cours'),
            TextColumn::make('duration')->label('Durée')->state(fn ($record) => $record->restored_at ? num($record->failed_at->diffInHours($record->restored_at), 1, 'fr').' h' : '—'),
            TextColumn::make('cause')->label('Cause')->formatStateUsing(fn ($state) => EquipmentFailure::CAUSES[$state] ?? $state)->placeholder('—'),
            TextColumn::make('ticket.reference')->label('Ordre de travail')->placeholder('Saisie manuelle'),
        ])->headerActions([CreateAction::make()->label('Ajouter une panne passée')])->recordActions([EditAction::make()]);
    }
}
