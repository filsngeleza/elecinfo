<?php

namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Filament\Support\Tr;
use App\Models\Service;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Fiches services par domaine (M01) : description, prestations, engagements, FAQ, lien vers le devis du domaine. */
class ServiceResource extends BaseResource
{
    protected static ?string $model = Service::class;

    protected static ?string $viewPermission = 'cms.manage';

    protected static ?string $managePermission = 'cms.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Site web';


    protected static ?string $navigationLabel = 'Services';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static ?string $modelLabel = 'service';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Domaine')->schema([
                Select::make('domain')->label('Domaine')->options(Fields::domainOptions())->required()->unique(ignoreRecord: true),
                TextInput::make('icon')->label('Icône (Lucide)')->maxLength(40),
                TextInput::make('position')->label('Ordre')->numeric()->default(0),
                Fields::image(),
            ])->columns(4),
            Section::make('Contenu')->schema([
                Tr::tabs(fn (string $l, bool $def) => [
                    ...Fields::titleSlug($l, $def),
                    Textarea::make("summary.$l")->label('Résumé')->required($def)->rows(2)->maxLength(300),
                    RichEditor::make("body.$l")->label('Présentation')->toolbarButtons([['bold', 'italic', 'link'], ['h2', 'h3'], ['bulletList', 'orderedList'], ['undo', 'redo']]),
                    TagsInput::make("offers.$l")->label('Prestations')->reorderable()->helperText('Une prestation par entrée.'),
                    TagsInput::make("benefits.$l")->label('Engagements')->reorderable(),
                    Repeater::make("faq.$l")->label('Questions fréquentes')->schema([
                        TextInput::make('q')->label('Question')->required(),
                        Textarea::make('a')->label('Réponse')->required()->rows(2),
                    ])->collapsible()->defaultItems(0),
                ]),
            ]),
            Fields::publishing(),
            Fields::seo(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('position')->label('#')->sortable(),
            TextColumn::make('title')->label('Service')->getStateUsing(fn ($record) => $record->tr('title', 'fr')),
            TextColumn::make('domain')->label('Domaine')->badge()->color('gray'),
            Fields::statusColumn(),
            TextColumn::make('updated_at')->label('Modifié')->since(),
        ])->recordActions([EditAction::make()])->reorderable('position')->defaultSort('position');
    }
}
