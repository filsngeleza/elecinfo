<?php

namespace App\Filament\Resources\EquipmentResource\RelationManagers;

use App\Models\StockItem;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Pièces de rechange de l'équipement, reliables à un article de stock (M07). */
class PartsRelationManager extends EquipmentRelationManager
{
    protected static string $relationship = 'parts';

    protected static ?string $title = 'Pièces de rechange';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Pièce')->required()->maxLength(190),
            TextInput::make('reference')->label('Référence fabricant')->maxLength(120),
            TextInput::make('quantity')->label('Quantité montée')->numeric()->minValue(0.01)->default(1)->required(),
            Select::make('stock_item_id')->label('Article de stock')->searchable()
                ->options(fn () => StockItem::query()->where('active', true)->orderBy('name')->get()->mapWithKeys(fn ($i) => [$i->id => $i->sku.' — '.$i->name])),
            TextInput::make('replace_every_months')->label('À remplacer tous les (mois)')->integer()->minValue(1),
        ])->columns(4);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Pièce'),
            TextColumn::make('reference')->label('Référence')->placeholder('—'),
            TextColumn::make('quantity')->label('Quantité')->formatStateUsing(fn ($state) => num((float) $state, fmod((float) $state, 1) ? 2 : 0, 'fr')),
            TextColumn::make('stockItem.sku')->label('Article de stock')->placeholder('—'),
            TextColumn::make('replace_every_months')->label('Remplacement')->formatStateUsing(fn ($state) => 'tous les '.$state.' mois')->placeholder('—'),
        ])->headerActions([CreateAction::make()])->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
