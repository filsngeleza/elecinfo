<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Lots du WBS (arborescence). */
class PhasesRelationManager extends ProjectRelationManager
{
    protected static string $relationship = 'phases';

    protected static ?string $title = 'Lots (WBS)';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Lot')->required()->maxLength(190),
            Select::make('parent_id')->label('Lot parent')->placeholder('— (lot principal)')
                ->options(fn ($record) => $this->getOwnerRecord()->phases()->when($record, fn ($q) => $q->whereKeyNot($record->id))->pluck('name', 'id')),
            TextInput::make('position')->label('Ordre')->numeric()->default(fn () => $this->getOwnerRecord()->phases()->max('position') + 1),
        ])->columns(3);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('wbs')->label('N°')->state(fn ($record) => $record->wbsCode()),
            TextColumn::make('name')->label('Lot'),
            TextColumn::make('parent.name')->label('Parent')->placeholder('—'),
            TextColumn::make('tasks_count')->label('Tâches')->counts('tasks'),
        ])->defaultSort('position')->headerActions([CreateAction::make()])->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
