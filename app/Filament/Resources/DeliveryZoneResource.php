<?php

namespace App\Filament\Resources;

use App\Models\DeliveryZone;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Zones de livraison de la boutique : communes couvertes, frais et délai (M06). */
class DeliveryZoneResource extends BaseResource
{
    protected static ?string $model = DeliveryZone::class;

    protected static ?string $viewPermission = 'shop.view';

    protected static ?string $managePermission = 'shop.pricing';

    protected static string|\UnitEnum|null $navigationGroup = 'Boutique';

    protected static ?string $navigationLabel = 'Zones de livraison';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?string $modelLabel = 'zone de livraison';

    protected static ?string $pluralModelLabel = 'zones de livraison';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('name')->label('Nom')->required()->maxLength(120),
                TagsInput::make('communes')->label('Communes couvertes')->placeholder('Ajouter une commune'),
                TextInput::make('fee')->label('Frais (USD)')->numeric()->minValue(0)->required()->default(0),
                TextInput::make('delay_days')->label('Délai (jours)')->numeric()->integer()->minValue(0)->required()->default(1),
                TextInput::make('position')->label('Ordre')->numeric()->integer()->default(0),
                Toggle::make('active')->label('Active')->default(true),
            ])->columns(2),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Zone')->searchable()->weight('bold'),
            TextColumn::make('communes')->label('Communes')->badge()->placeholder('—'),
            TextColumn::make('fee')->label('Frais')->money('USD'),
            TextColumn::make('delay_days')->label('Délai (j)'),
            IconColumn::make('active')->label('Active')->boolean(),
        ])->defaultSort('position')->recordActions([EditAction::make()]);
    }
}
