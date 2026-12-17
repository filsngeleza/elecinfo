<?php

namespace App\Filament\Resources;

use App\Models\Tool;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Outillage et matériel réservables par les projets. */
class ToolResource extends BaseResource
{
    protected static ?string $model = Tool::class;

    protected static ?string $viewPermission = 'projects.view';

    protected static ?string $managePermission = 'projects.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Projets';

    protected static ?string $navigationLabel = 'Équipements';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-wrench';

    protected static ?string $modelLabel = 'équipement';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->label('Code')->required()->maxLength(30)->unique(ignoreRecord: true),
            TextInput::make('name')->label('Désignation')->required()->maxLength(190),
            Toggle::make('active')->label('Disponible à la réservation')->default(true),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('code')->label('Code')->searchable(),
            TextColumn::make('name')->label('Désignation')->searchable(),
            IconColumn::make('active')->label('Disponible')->boolean(),
            TextColumn::make('bookings_count')->label('Réservations')->counts('bookings'),
        ])->recordActions([EditAction::make()]);
    }
}
