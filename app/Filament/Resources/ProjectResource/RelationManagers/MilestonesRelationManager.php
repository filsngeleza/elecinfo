<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MilestonesRelationManager extends ProjectRelationManager
{
    protected static string $relationship = 'milestones';

    protected static ?string $title = 'Jalons';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Jalon')->required()->maxLength(190),
            DatePicker::make('due_date')->label('Date cible')->native(false)->required(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Jalon'),
            TextColumn::make('due_date')->label('Date cible')->date('d/m/Y'),
            TextColumn::make('state')->label('État')->badge()
                ->state(fn ($record) => $record->reached_at ? 'Atteint le '.$record->reached_at->format('d/m/Y') : ($record->isOverdue() ? 'En retard' : 'À venir'))
                ->color(fn ($record) => $record->reached_at ? 'success' : ($record->isOverdue() ? 'danger' : 'gray')),
        ])->defaultSort('due_date')->headerActions([CreateAction::make()])
            ->recordActions([
                Action::make('reach')->label('Atteint')->icon('heroicon-o-flag')->color('success')
                    ->visible(fn ($record) => ! $record->reached_at && ! $this->isReadOnly())
                    ->action(fn ($record) => $record->update(['reached_at' => now()])),
                EditAction::make(), DeleteAction::make(),
            ]);
    }
}
