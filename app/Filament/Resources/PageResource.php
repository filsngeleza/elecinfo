<?php

namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Filament\Support\Tr;
use App\Models\Media;
use App\Models\Page;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Pages institutionnelles et légales, éditeur visuel par blocs, bilingue (M01). */
class PageResource extends BaseResource
{
    protected static ?string $model = Page::class;

    protected static ?string $viewPermission = 'cms.manage';

    protected static ?string $managePermission = 'cms.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Site web';

    protected static ?string $navigationLabel = 'Pages';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-window';

    protected static ?string $modelLabel = 'page';

    protected static ?int $navigationSort = 1;

    public static function blocks(): array
    {
        $icons = ['zap' => 'Éclair', 'sun' => 'Soleil', 'monitor-smartphone' => 'Écran', 'cpu' => 'Puce', 'house-wifi' => 'Maison connectée', 'wrench' => 'Clé', 'clipboard-check' => 'Contrôle', 'shield-check' => 'Bouclier', 'hard-hat' => 'Casque', 'eye' => 'Œil', 'leaf' => 'Feuille', 'handshake' => 'Poignée de main', 'calendar-clock' => 'Calendrier', 'file-text' => 'Document', 'battery-charging' => 'Batterie', 'network' => 'Réseau'];

        return [
            Block::make('rich_text')->label('Texte')->icon('heroicon-o-bars-3-bottom-left')->schema([
                RichEditor::make('content')->label('Contenu')->toolbarButtons([['bold', 'italic', 'link'], ['h2', 'h3'], ['bulletList', 'orderedList', 'blockquote'], ['table'], ['undo', 'redo']])->required(),
            ]),
            Block::make('cards')->label('Cartes')->icon('heroicon-o-squares-2x2')->schema([
                TextInput::make('title')->label('Titre de la section'),
                Repeater::make('items')->label('Cartes')->schema([
                    Select::make('icon')->label('Icône')->options($icons),
                    TextInput::make('title')->label('Titre')->required(),
                    Textarea::make('text')->label('Texte')->rows(2),
                ])->columns(3)->defaultItems(3)->reorderable()->collapsible(),
            ]),
            Block::make('image')->label('Image')->icon('heroicon-o-photo')->schema([
                Select::make('media_id')->label('Image')->options(fn () => Media::query()->latest()->limit(200)->get()->mapWithKeys(fn ($m) => [$m->id => $m->tr('alt', 'fr') ?: basename($m->path)]))->searchable()->required(),
                TextInput::make('caption')->label('Légende'),
            ]),
            Block::make('cta')->label('Appel à l\'action')->icon('heroicon-o-cursor-arrow-rays')->schema([
                TextInput::make('title')->label('Titre')->required(),
                TextInput::make('text')->label('Texte'),
                Select::make('route')->label('Lien vers')->options(['quote.create' => 'Demande de devis', 'intervention.create' => 'Demande d\'intervention', 'simulator' => 'Simulateur solaire', 'contact' => 'Contact', 'services.index' => 'Services', 'contracts' => 'Contrats de maintenance']),
                TextInput::make('label')->label('Texte du bouton'),
            ])->columns(2),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Contenu')->schema([
                Tr::tabs(fn (string $l, bool $def) => [
                    ...Fields::titleSlug($l, $def),
                    Textarea::make("intro.$l")->label('Introduction')->rows(2)->maxLength(400),
                    Builder::make("blocks.$l")->label('Blocs de contenu')->blocks(static::blocks())->collapsible()->blockNumbers(false)->addActionLabel('Ajouter un bloc'),
                ]),
            ]),
            Fields::publishing(),
            Section::make('Options')->schema([
                TextInput::make('key')->label('Clé système')->disabled()->helperText('Pages reliées au menu du site (à propos, mentions légales, etc.).'),
                Fields::image(),
                Toggle::make('needs_legal_review')->label('À faire valider par un juriste')->helperText('Rappel interne, sans effet sur l\'affichage.'),
            ])->columns(3),
            Fields::seo(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Titre')->getStateUsing(fn ($record) => $record->tr('title', 'fr'))->searchable(query: fn ($query, $search) => $query->where('title->fr', 'like', "%$search%")),
            TextColumn::make('key')->label('Clé')->badge()->color('gray'),
            Fields::statusColumn(),
            IconColumn::make('needs_legal_review')->label('Validation juridique')->boolean()->trueIcon('heroicon-o-exclamation-triangle')->trueColor('warning')->falseIcon(''),
            TextColumn::make('updated_at')->label('Modifié')->since()->sortable(),
        ])->recordActions([EditAction::make()])->defaultSort('updated_at', 'desc');
    }
}
