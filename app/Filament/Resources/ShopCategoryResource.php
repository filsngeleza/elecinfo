<?php

namespace App\Filament\Resources;

use App\Filament\Support\Tr;
use App\Models\ShopCategory;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/** Arborescence des catégories de la boutique (M06). */
class ShopCategoryResource extends BaseResource
{
    protected static ?string $model = ShopCategory::class;

    protected static ?string $viewPermission = 'products.manage';

    protected static ?string $managePermission = 'products.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Catalogue et tarifs';

    protected static ?string $navigationLabel = 'Catégories boutique';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?string $modelLabel = 'catégorie';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Select::make('parent_id')->label('Catégorie parente')->options(fn (?ShopCategory $record) => collect(ShopCategory::options())->except($record ? $record->descendantIds() : [])->all())->placeholder('Aucune (premier niveau)'),
                TextInput::make('position')->label('Ordre')->numeric()->integer()->default(0),
                Tr::tabs(fn (string $l, bool $def) => [
                    TextInput::make("name.$l")->label('Nom')->required($def)->maxLength(120)->live(onBlur: true)
                        ->afterStateUpdated(fn ($state, callable $set, callable $get) => blank($get("slug.$l")) && filled($state) ? $set("slug.$l", Str::slug($state)) : null),
                    TextInput::make("slug.$l")->label('Adresse (URL)')->required($def)->maxLength(120)->alphaDash(),
                    Textarea::make("description.$l")->label('Description')->rows(2)->maxLength(300),
                ]),
            ])->columns(2),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->withCount('products')->with('parent'))->columns([
            TextColumn::make('name')->label('Catégorie')->getStateUsing(fn (ShopCategory $record) => ShopCategory::options()[$record->id] ?? $record->tr('name', 'fr')),
            TextColumn::make('parent.name')->label('Parente')->getStateUsing(fn (ShopCategory $record) => $record->parent?->tr('name', 'fr'))->placeholder('—'),
            TextColumn::make('products_count')->label('Produits'),
            TextColumn::make('position')->label('Ordre')->sortable(),
        ])->defaultSort('position')->recordActions([EditAction::make()]);
    }
}
