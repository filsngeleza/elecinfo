<?php

namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Filament\Support\Tr;
use App\Http\Controllers\Site\CatalogController;
use App\Models\Product;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Catalogue du matériel (socle du module M06, la vente en ligne arrive en phase 7). */
class ProductResource extends BaseResource
{
    protected static ?string $model = Product::class;

    protected static ?string $viewPermission = 'products.manage';

    protected static ?string $managePermission = 'products.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Catalogue et tarifs';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?string $modelLabel = 'produit';

    protected static ?string $navigationLabel = 'Catalogue matériel';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Produit')->schema([
                Select::make('category')->label('Catégorie')->options(fn () => CatalogController::categoryLabels())->required(),
                TextInput::make('brand')->label('Marque'),
                TextInput::make('sku')->label('Référence')->unique(ignoreRecord: true),
                Fields::image(),
                Tr::tabs(fn (string $l, bool $def) => [
                    ...Fields::titleSlug($l, $def, 'name', 'Nom'),
                    RichEditor::make("description.$l")->label('Description'),
                    Repeater::make("specs.$l")->label('Caractéristiques')->schema([TextInput::make('label')->label('Caractéristique')->required(), TextInput::make('value')->label('Valeur')->required()])->columns(2)->defaultItems(0),
                ]),
            ])->columns(2),
            Section::make('Prix')->schema([
                TextInput::make('price')->label('Prix indicatif')->numeric()->minValue(0),
                Select::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF'])->default('USD'),
                Toggle::make('show_price')->label('Afficher le prix sur le site'),
                FileUpload::make('datasheet_path')->label('Fiche technique (PDF)')->disk('public')->directory('datasheets')->acceptedFileTypes(['application/pdf'])->maxSize(10240),
            ])->columns(4),
            Fields::publishing(),
            Fields::seo(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Produit')->getStateUsing(fn ($record) => $record->tr('name', 'fr'))->searchable(query: fn ($query, $search) => $query->where('name->fr', 'like', "%$search%")->orWhere('sku', 'like', "%$search%")),
            TextColumn::make('category')->label('Catégorie')->badge(),
            TextColumn::make('brand')->label('Marque'),
            TextColumn::make('price')->label('Prix')->money(fn ($record) => $record->currency),
            Fields::statusColumn(),
        ])->filters([SelectFilter::make('category')->options(fn () => CatalogController::categoryLabels())])->recordActions([EditAction::make()]);
    }
}
