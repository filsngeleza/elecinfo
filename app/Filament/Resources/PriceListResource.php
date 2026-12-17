<?php

namespace App\Filament\Resources;

use App\Models\Client;
use App\Models\PriceList;
use App\Models\Product;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Grilles de prix professionnelles : prix négociés par client ou par segment (M06). */
class PriceListResource extends BaseResource
{
    protected static ?string $model = PriceList::class;

    protected static ?string $viewPermission = 'shop.pricing';

    protected static ?string $managePermission = 'shop.pricing';

    protected static string|\UnitEnum|null $navigationGroup = 'Boutique';

    protected static ?string $navigationLabel = 'Prix négociés';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static ?string $modelLabel = 'grille de prix';

    protected static ?string $pluralModelLabel = 'grilles de prix';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('name')->label('Nom')->required()->maxLength(120),
                Select::make('client_id')->label('Client')->searchable()->getSearchResultsUsing(fn (string $s) => Client::query()->where('name', 'like', "%$s%")->limit(30)->pluck('name', 'id'))
                    ->getOptionLabelUsing(fn ($value) => Client::query()->find($value)?->name)->requiredWithout('segment'),
                Select::make('segment')->label('ou segment de clients')->options(fn () => Client::query()->whereNotNull('segment')->distinct()->orderBy('segment')->pluck('segment', 'segment'))->requiredWithout('client_id'),
                TextInput::make('discount_pct')->label('Remise générale (%)')->numeric()->minValue(0)->maxValue(90)->helperText('Appliquée aux produits sans prix négocié dans la liste ci-dessous.'),
                Toggle::make('active')->label('Active')->default(true),
            ])->columns(2),
            Section::make('Prix par produit (USD HT)')->schema([
                Repeater::make('items')->relationship()->hiddenLabel()->defaultItems(0)->schema([
                    Select::make('product_id')->label('Produit')->required()->searchable()->distinct()
                        ->options(fn () => Product::query()->orderBy('sku')->get()->mapWithKeys(fn ($p) => [$p->id => trim(($p->sku ? $p->sku.' — ' : '').$p->tr('name', 'fr'))]))->columnSpan(2),
                    TextInput::make('price')->label('Prix négocié')->numeric()->minValue(0)->required(),
                ])->columns(3),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with('client')->withCount('items'))->columns([
            TextColumn::make('name')->label('Grille')->searchable()->weight('bold'),
            TextColumn::make('client.name')->label('Client')->placeholder('—'),
            TextColumn::make('segment')->label('Segment')->placeholder('—'),
            TextColumn::make('discount_pct')->label('Remise')->suffix(' %')->placeholder('—'),
            TextColumn::make('items_count')->label('Produits'),
            IconColumn::make('active')->label('Active')->boolean(),
        ])->recordActions([EditAction::make()]);
    }
}
