<?php

namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Filament\Support\Tr;
use App\Models\Popup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Pop-up publicitaires du site public (promotion, offre du moment, événement). */
class PopupResource extends BaseResource
{
    protected static ?string $model = Popup::class;

    protected static ?string $viewPermission = 'cms.manage';

    protected static ?string $managePermission = 'cms.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Site web';

    protected static ?string $navigationLabel = 'Pop-up publicitaires';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $modelLabel = 'pop-up publicitaire';

    protected static ?string $pluralModelLabel = 'pop-up publicitaires';

    protected static ?int $navigationSort = 7;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Contenu')->schema([
                TextInput::make('name')->label('Nom interne')->required()->maxLength(190)
                    ->helperText('Pour vous repérer dans la liste, non affiché sur le site. Ex. « Promo kits solaires décembre ».'),
                Fields::image('image_id', 'Image (facultative)'),
                Tr::tabs(fn (string $l, bool $def) => [
                    TextInput::make("title.$l")->label('Titre')->required($def)->maxLength(120),
                    Textarea::make("body.$l")->label('Texte')->rows(3)->maxLength(600),
                    TextInput::make("cta_label.$l")->label('Texte du bouton')->maxLength(40)->placeholder('Ex. « Voir l\'offre »'),
                ]),
                TextInput::make('cta_url')->label('Lien du bouton')->maxLength(500)
                    ->regex('#^(https?://|/)\S*$#')
                    ->helperText('Adresse complète (https://…) ou chemin du site (/fr/boutique). Vide = pas de bouton.')
                    ->requiredWith('cta_label.'.config('elecinfo.default_locale')),
            ])->columns(2),
            Section::make('Affichage')->schema([
                Select::make('pages')->label('Pages')->options(Popup::PAGES)->default('all')->required(),
                Select::make('frequency')->label('Fréquence pour un même visiteur')->options(Popup::FREQUENCIES)->default('daily')->required(),
                TextInput::make('delay_seconds')->label('Délai avant affichage (secondes)')->integer()->minValue(0)->maxValue(120)->default(5)->required(),
                TextInput::make('position')->label('Priorité')->integer()->default(0)
                    ->helperText('Si plusieurs pop-up sont en ligne, seul le plus prioritaire (plus petit nombre) s\'affiche.'),
            ])->columns(2),
            Fields::publishing(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nom')->searchable()->description(fn (Popup $r) => $r->tr('title', 'fr'))->wrap(),
            Fields::statusColumn(),
            TextColumn::make('pages')->label('Pages')->formatStateUsing(fn ($state) => Popup::PAGES[$state] ?? $state),
            TextColumn::make('publish_at')->label('Début')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->placeholder('Immédiat'),
            TextColumn::make('unpublish_at')->label('Fin')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->placeholder('Sans fin'),
            TextColumn::make('views_count')->label('Affichages')->numeric(),
            TextColumn::make('clicks_count')->label('Clics')->numeric(),
        ])->reorderable('position')->defaultSort('position')->recordActions([EditAction::make()]);
    }
}
