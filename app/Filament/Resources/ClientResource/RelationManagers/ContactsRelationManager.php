<?php

namespace App\Filament\Resources\ClientResource\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ContactsRelationManager extends RelationManager
{
    protected static string $relationship = 'contacts';

    protected static ?string $title = 'Contacts';

    public function isReadOnly(): bool
    {
        return ! auth()->user()->can('crm.manage');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nom')->required(),
            TextInput::make('role')->label('Fonction'),
            TextInput::make('email')->label('E-mail')->email(),
            TextInput::make('phone')->label('Téléphone')->tel(),
            Toggle::make('is_primary')->label('Contact principal'),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nom'),
            TextColumn::make('role')->label('Fonction'),
            TextColumn::make('email')->label('E-mail')->copyable(),
            TextColumn::make('phone')->label('Téléphone')->copyable(),
            IconColumn::make('is_primary')->label('Principal')->boolean(),
        ])->headerActions([CreateAction::make()])->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
