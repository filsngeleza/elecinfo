<?php

namespace App\Filament\Resources;

use App\Filament\Support\Tr;
use App\Models\Media;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Médiathèque : images du site, converties en WebP, texte alternatif obligatoire (accessibilité, SEO). */
class MediaResource extends BaseResource
{
    protected static ?string $model = Media::class;

    protected static ?string $viewPermission = 'cms.manage';

    protected static ?string $managePermission = 'cms.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Actualités et médias';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static ?string $modelLabel = 'image';

    protected static ?string $pluralModelLabel = 'images';

    protected static ?string $navigationLabel = 'Médiathèque';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                FileUpload::make('path')->label('Image')->disk('public')->directory('media/'.date('Y/m'))
                    ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(10240)
                    ->required()->visibleOn('create')
                    ->helperText('JPEG, PNG ou WebP, 10 Mo maximum. Les métadonnées (dont la position GPS) sont supprimées.'),
                Tr::tabs(fn (string $l, bool $def) => [
                    TextInput::make("alt.$l")->label('Texte alternatif')->required($def)->maxLength(180)
                        ->helperText('Décrivez ce que montre l\'image (ex. « Panneaux solaires installés sur un toit à Kinshasa »).'),
                ], 'alt'),
                TextInput::make('credit')->label('Crédit photo')->maxLength(120),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            ImageColumn::make('path')->label('Aperçu')->disk('public')->imageHeight(56),
            TextColumn::make('alt')->label('Texte alternatif')->formatStateUsing(fn ($record) => $record->tr('alt', 'fr'))->wrap()->searchable(),
            TextColumn::make('dimensions')->label('Taille')->state(fn ($record) => $record->width ? $record->width.' × '.$record->height : '—'),
            TextColumn::make('size')->label('Poids')->formatStateUsing(fn ($state) => number_format($state / 1024, 0, ',', ' ').' Ko'),
            TextColumn::make('created_at')->label('Ajoutée le')->dateTime('d/m/Y')->sortable(),
        ])->defaultSort('created_at', 'desc')->recordActions([EditAction::make()]);
    }
}
