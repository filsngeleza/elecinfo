<?php

namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Filament\Support\Tr;
use App\Http\Controllers\Site\CatalogController;
use App\Models\Product;
use App\Models\ShopCategory;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Catalogue du matériel et fiches de la boutique en ligne (M06). */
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
            Section::make('Boutique en ligne')->schema([
                Select::make('categories')->label('Catégories de la boutique')->multiple()->relationship('categories', 'id')
                    ->getOptionLabelFromRecordUsing(fn (ShopCategory $c) => ShopCategory::options()[$c->id] ?? $c->tr('name', 'fr'))->preload()->columnSpanFull(),
                Toggle::make('orderable')->label('Commandable en ligne')->helperText('Exige un prix affiché, en USD. Sinon, la fiche propose « Demander un prix ».'),
                Select::make('out_of_stock_mode')->label('Hors stock')->options(['backorder' => 'Sur commande', 'unavailable' => 'Indisponible'])->default('backorder')->required(),
                TextInput::make('warranty_months')->label('Garantie (mois)')->numeric()->integer()->minValue(0)->maxValue(240),
                TextInput::make('promo_price')->label('Prix promotionnel (USD)')->numeric()->minValue(0)->lt('price'),
                DateTimePicker::make('promo_starts_at')->label('Promotion du')->seconds(false)->timezone(config('elecinfo.timezone'))->native(false),
                DateTimePicker::make('promo_ends_at')->label('Promotion jusqu\'au')->seconds(false)->timezone(config('elecinfo.timezone'))->native(false)->after('promo_starts_at'),
            ])->columns(3),
            Section::make('Caractéristiques filtrables')->description('Valeurs numériques utilisées pour les filtres et la comparaison.')->schema(
                collect(Product::FEATURES)->map(fn ($f, $k) => TextInput::make("features.$k")->label($f[0].' ('.$f[2].')')->numeric()->minValue(0))->values()->all()
            )->columns(3)->collapsed(),
            Section::make('Galerie et documents')->schema([
                Repeater::make('files')->label('')->relationship()->orderColumn('position')->defaultItems(0)->schema([
                    Select::make('kind')->label('Type')->options(['image' => 'Image', 'document' => 'Document'])->default('image')->required()->live(),
                    Fields::image('media_id', 'Image')->visible(fn ($get) => $get('kind') === 'image')->required(fn ($get) => $get('kind') === 'image'),
                    FileUpload::make('path')->label('Document (PDF)')->disk('public')->directory('product-docs')->acceptedFileTypes(['application/pdf'])->maxSize(10240)
                        ->visible(fn ($get) => $get('kind') === 'document')->required(fn ($get) => $get('kind') === 'document'),
                    TextInput::make('title.fr')->label('Titre (FR)'),
                    TextInput::make('title.en')->label('Titre (EN)'),
                ])->columns(2),
            ])->collapsed(),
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
            IconColumn::make('orderable')->label('En ligne')->boolean(),
            Fields::statusColumn(),
        ])->filters([SelectFilter::make('category')->options(fn () => CatalogController::categoryLabels())])->recordActions([EditAction::make()]);
    }
}
