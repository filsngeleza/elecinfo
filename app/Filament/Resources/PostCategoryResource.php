<?php

namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Filament\Support\Tr;
use App\Models\PostCategory;
use Filament\Actions\EditAction;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PostCategoryResource extends BaseResource
{
    protected static ?string $model = PostCategory::class;

    protected static ?string $viewPermission = 'cms.manage';

    protected static ?string $managePermission = 'cms.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Actualités et médias';


    protected static ?string $navigationLabel = 'Catégories d\'articles';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?string $modelLabel = 'catégorie d\'articles';

    protected static ?string $pluralModelLabel = 'catégories d\'articles';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Tr::tabs(fn (string $l, bool $def) => Fields::titleSlug($l, $def, 'name', 'Nom'))])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nom')->getStateUsing(fn ($record) => $record->tr('name', 'fr')),
            TextColumn::make('posts_count')->label('Articles')->counts('posts'),
        ])->recordActions([EditAction::make()]);
    }
}
