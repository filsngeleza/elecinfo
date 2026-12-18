<?php

namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Filament\Support\Tr;
use App\Models\CaseStudy;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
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

/** Réalisations et projets : publication bloquée sans accord écrit du client, document joint (règle M01). */
class CaseStudyResource extends BaseResource
{
    protected static ?string $model = CaseStudy::class;

    protected static ?string $viewPermission = 'cms.manage';

    protected static ?string $managePermission = 'cms.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Site web';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-trophy';

    protected static ?string $modelLabel = 'réalisation';

    protected static ?string $navigationLabel = 'Réalisations et projets';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Accord du client')->description('Obligatoire avant toute publication : aucune réalisation n\'est publiée sans accord écrit.')->schema([
                Select::make('client_id')->label('Client (CRM)')->relationship('client', 'name')->searchable()->preload(),
                TextInput::make('client_display_name')->label('Nom affiché')->helperText('Tel qu\'autorisé par le client. Vide = anonyme.'),
                Toggle::make('client_consent')->label('Accord écrit du client obtenu'),
                FileUpload::make('consent_document_path')->label('Document d\'accord (PDF ou image)')->disk('local')->directory('private/consents')->visibility('private')
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->maxSize(10240),
            ])->columns(2),
            Section::make('Présentation')->schema([
                Select::make('kind')->label('Type')->options(['realisation' => 'Réalisation terminée', 'projet' => 'Projet en cours'])->required()->default('realisation'),
                Select::make('domain')->label('Domaine')->options(Fields::domainOptions(false))->required(),
                TextInput::make('location')->label('Lieu')->placeholder('Gombe, Kinshasa'),
                DatePicker::make('completed_on')->label('Date de fin (ou prévue)'),
                Fields::image(),
                Tr::tabs(fn (string $l, bool $def) => [
                    ...Fields::titleSlug($l, $def),
                    Textarea::make("summary.$l")->label('Résumé')->rows(2),
                    RichEditor::make("context.$l")->label('Contexte'),
                    RichEditor::make("solution.$l")->label('Solution'),
                    RichEditor::make("results.$l")->label('Résultats (mesurés)'),
                ]),
            ])->columns(2),
            Fields::publishing(),
            Fields::social(),
            Fields::seo(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Titre')->getStateUsing(fn ($record) => $record->tr('title', 'fr'))->wrap(),
            TextColumn::make('kind')->label('Type')->badge()->formatStateUsing(fn ($s) => $s === 'projet' ? 'Projet' : 'Réalisation'),
            TextColumn::make('domain')->label('Domaine'),
            IconColumn::make('client_consent')->label('Accord client')->boolean(),
            Fields::statusColumn(),
        ])->recordActions([EditAction::make()]);
    }
}
