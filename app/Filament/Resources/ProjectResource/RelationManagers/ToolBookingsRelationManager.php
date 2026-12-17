<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Models\Tool;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Réservation d'outillage : un équipement réservé n'est pas réservable sur la même période par un autre projet. */
class ToolBookingsRelationManager extends ProjectRelationManager
{
    protected static string $relationship = 'toolBookings';

    protected static ?string $title = 'Équipements';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('tool_id')->label('Équipement')->options(fn () => Tool::query()->where('active', true)->orderBy('name')->get()->mapWithKeys(fn ($t) => [$t->id => $t->code.' — '.$t->name]))->searchable()->required(),
            DatePicker::make('from_date')->label('Du')->native(false)->required(),
            DatePicker::make('to_date')->label('Au')->native(false)->required()->afterOrEqual('from_date'),
        ])->columns(3);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('tool.name')->label('Équipement')->description(fn ($record) => $record->tool?->code),
            TextColumn::make('from_date')->label('Du')->date('d/m/Y'),
            TextColumn::make('to_date')->label('Au')->date('d/m/Y'),
        ])->headerActions([CreateAction::make()->mutateDataUsing(fn (array $data) => $data + ['booked_by' => auth()->id()])])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
