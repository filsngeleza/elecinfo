<?php

namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Filament\Support\Tr;
use App\Models\Post;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Actualités et blog (M01). */
class PostResource extends BaseResource
{
    protected static ?string $model = Post::class;

    protected static ?string $viewPermission = 'cms.manage';

    protected static ?string $managePermission = 'cms.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Actualités et médias';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-newspaper';

    protected static ?string $modelLabel = 'article';

    protected static ?string $navigationLabel = 'Actualités';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Article')->schema([
                Tr::tabs(fn (string $l, bool $def) => [
                    ...Fields::titleSlug($l, $def),
                    Textarea::make("excerpt.$l")->label('Extrait')->rows(2)->maxLength(300),
                    RichEditor::make("body.$l")->label('Texte')->required($def),
                ]),
            ]),
            Section::make('Classement')->schema([
                Select::make('post_category_id')->label('Catégorie')->relationship('category', 'id')->getOptionLabelFromRecordUsing(fn ($record) => $record->tr('name', 'fr'))->preload(),
                Fields::image(),
                Hidden::make('author_id')->default(fn () => auth()->id()),
            ])->columns(2),
            Fields::publishing(),
            Fields::social(),
            Fields::seo(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Titre')->getStateUsing(fn ($record) => $record->tr('title', 'fr'))->searchable(query: fn ($query, $search) => $query->where('title->fr', 'like', "%$search%"))->wrap(),
            TextColumn::make('category.name')->label('Catégorie')->getStateUsing(fn ($record) => $record->category?->tr('name', 'fr')),
            Fields::statusColumn(),
            TextColumn::make('publish_at')->label('Publication')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->sortable(),
            TextColumn::make('author.name')->label('Auteur'),
        ])->filters([SelectFilter::make('status')->options(['draft' => 'Brouillon', 'published' => 'Publié'])])
            ->recordActions([EditAction::make()])->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['category', 'author']));
    }
}
