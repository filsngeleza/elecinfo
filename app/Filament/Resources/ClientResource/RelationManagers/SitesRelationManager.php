<?php

namespace App\Filament\Resources\ClientResource\RelationManagers;

use App\Support\QuoteForm;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Sites d'intervention du client (domicile, agence, usine…). */
class SitesRelationManager extends RelationManager
{
    protected static string $relationship = 'sites';

    protected static ?string $title = 'Sites';

    public function isReadOnly(): bool
    {
        return ! auth()->user()->can('crm.manage');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nom du site')->required()->placeholder('Siège, domicile, entrepôt…'),
            TextInput::make('address')->label('Adresse'),
            Select::make('commune')->label('Commune')->options(array_combine(QuoteForm::COMMUNES, QuoteForm::COMMUNES))->searchable(),
            TextInput::make('city')->label('Ville')->default('Kinshasa'),
            TextInput::make('latitude')->label('Latitude')->numeric()->minValue(-90)->maxValue(90),
            TextInput::make('longitude')->label('Longitude')->numeric()->minValue(-180)->maxValue(180),
            Textarea::make('access_notes')->label('Accès, repères, consignes')->rows(2)->columnSpanFull(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Site'),
            TextColumn::make('address')->label('Adresse')->description(fn ($record) => $record->commune),
            TextColumn::make('access_notes')->label('Accès')->limit(60),
        ])->headerActions([CreateAction::make()])->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
