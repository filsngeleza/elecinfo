<?php

namespace App\Filament\Support;

use App\Models\Media;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Str;

class Fields
{
    /** Statut et publication programmée (heure de Kinshasa). Publier exige la permission cms.publish. */
    public static function publishing(): Section
    {
        return Section::make('Publication')
            ->schema([
                Select::make('status')->label('Statut')->options(['draft' => 'Brouillon', 'published' => 'Publié'])->default('draft')->required()
                    ->disableOptionWhen(fn (string $value) => $value === 'published' && ! auth()->user()?->can('cms.publish'))
                    ->helperText('Un contenu « Publié » n\'apparaît qu\'à partir de la date de publication.'),
                DateTimePicker::make('publish_at')->label('Publier à partir du')->seconds(false)->timezone(config('elecinfo.timezone'))->native(false),
                DateTimePicker::make('unpublish_at')->label('Dépublier le')->seconds(false)->timezone(config('elecinfo.timezone'))->native(false)->after('publish_at'),
            ])->columns(3);
    }

    public static function seo(): Section
    {
        return Section::make('Référencement (SEO)')->collapsed()->schema([
            Tr::tabs(fn (string $l) => [
                TextInput::make("seo_title.$l")->label('Titre SEO')->maxLength(65)->helperText('60 caractères environ. Vide = titre du contenu.'),
                Textarea::make("seo_description.$l")->label('Méta-description')->maxLength(170)->rows(2)->helperText('150 à 160 caractères, unique pour chaque page.'),
            ], 'seo'),
        ]);
    }

    /** Titre + slug synchronisés pour une langue. */
    public static function titleSlug(string $l, bool $required, string $field = 'title', string $label = 'Titre'): array
    {
        return [
            TextInput::make("$field.$l")->label($label)->required($required)->maxLength(160)->live(onBlur: true)
                ->afterStateUpdated(function ($state, callable $set, callable $get) use ($l) {
                    if (blank($get("slug.$l")) && filled($state)) {
                        $set("slug.$l", Str::slug($state));
                    }
                }),
            TextInput::make("slug.$l")->label('Adresse (slug)')->required($required)->maxLength(160)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                ->helperText('Minuscules, chiffres et tirets. Modifier une adresse publiée casse les liens existants.'),
        ];
    }

    public static function image(string $field = 'image_id', string $label = 'Image'): Select
    {
        return Select::make($field)->label($label)
            ->relationship(str_replace('_id', '', $field), 'path')
            ->getOptionLabelFromRecordUsing(fn (Media $m) => ($m->tr('alt', 'fr') ?: basename($m->path)))
            ->searchable()->preload()
            ->helperText('Ajouter les images dans « Médiathèque » (texte alternatif obligatoire, conversion WebP automatique).');
    }

    public static function statusColumn(): TextColumn
    {
        return TextColumn::make('status')->label('Statut')->badge()
            ->formatStateUsing(fn ($state, $record) => $state === 'published' ? ($record->isPublished() ? 'En ligne' : 'Programmé / expiré') : 'Brouillon')
            ->color(fn ($state, $record) => $state === 'published' ? ($record->isPublished() ? 'success' : 'warning') : 'gray');
    }

    public static function domainOptions(bool $withCommerce = true): array
    {
        return collect(config('elecinfo.domains'))->when(! $withCommerce, fn ($c) => $c->except('commerce'))->map(fn ($d) => $d['fr'])->all();
    }
}
