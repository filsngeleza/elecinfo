<?php

namespace App\Filament\Resources\SupplierResource\RelationManagers;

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
use Illuminate\Database\Eloquent\Model;

class ContactsRelationManager extends RelationManager
{
    protected static string $relationship = 'contacts';

    protected static ?string $title = 'Contacts';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('stock.view');
    }

    public function isReadOnly(): bool
    {
        return ! auth()->user()->can('suppliers.manage');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nom')->required()->maxLength(190),
            TextInput::make('role')->label('Fonction')->maxLength(190),
            TextInput::make('email')->label('E-mail')->email()->maxLength(190),
            TextInput::make('phone')->label('Téléphone')->tel()->maxLength(40),
            Toggle::make('is_primary')->label('Contact principal'),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nom')->weight('bold'),
            TextColumn::make('role')->label('Fonction')->placeholder('—'),
            TextColumn::make('email')->label('E-mail')->placeholder('—'),
            TextColumn::make('phone')->label('Téléphone')->placeholder('—'),
            IconColumn::make('is_primary')->label('Principal')->boolean(),
        ])->headerActions([CreateAction::make()->label('Ajouter un contact')])->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
