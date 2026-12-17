<?php

namespace App\Filament\Resources;

use App\Models\SiteText;
use App\Support\SiteTexts;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * « Textes du site » : chaque texte fixe des pages publiques (titres, boutons, paragraphes, menus, pied de page…)
 * peut être réécrit en français et en anglais. Un champ vide rétablit le texte d'origine.
 */
class SiteTextResource extends BaseResource
{
    protected static ?string $model = SiteText::class;

    protected static ?string $viewPermission = 'cms.manage';

    protected static ?string $managePermission = 'cms.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Site web';

    protected static ?string $navigationLabel = 'Textes du site';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-language';

    protected static ?string $modelLabel = 'texte du site';

    protected static ?string $pluralModelLabel = 'textes du site';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;   // les textes viennent des pages du site (recensement automatique)
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Texte d\'origine')->schema([
                TextEntry::make('page')->label('Zone du site'),
                TextEntry::make('key')->label('Français (d\'origine)'),
                TextEntry::make('original_en')->label('Anglais (d\'origine)')
                    ->state(fn (?SiteText $record) => $record?->originalEn() ?: '—'),
            ])->columns(1),
            Section::make('Texte affiché sur le site')
                ->description('Laissez un champ vide pour revenir au texte d\'origine. Les mots commençant par « : » (par exemple :name) sont remplacés automatiquement sur le site : gardez-les tels quels.')
                ->schema([
                    Textarea::make('fr')->label('Français')->rows(3)->maxLength(5000)
                        ->rules([fn (?SiteText $record) => self::placeholderRule($record?->key ?? '')]),
                    Textarea::make('en')->label('Anglais')->rows(3)->maxLength(5000)
                        ->rules([fn (?SiteText $record) => self::placeholderRule($record?->originalEn() ?: ($record?->key ?? ''))]),
                ])->columns(1),
        ])->columns(1);
    }

    /** Les variables :nom du texte d'origine doivent rester présentes dans le texte modifié. */
    public static function placeholderRule(string $original): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($original) {
            if (blank($value)) {
                return;
            }
            $missing = array_diff(SiteTexts::placeholders($original), SiteTexts::placeholders((string) $value));
            if ($missing) {
                $fail('Gardez '.implode(', ', array_map(fn ($p) => ':'.$p, $missing)).' dans le texte : cette partie est remplie automatiquement sur le site.');
            }
        };
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('page')->label('Zone du site')->sortable()->badge(),
            TextColumn::make('key')->label('Texte d\'origine')->searchable()->wrap()->limit(160),
            TextColumn::make('fr')->label('Français modifié')->searchable()->wrap()->limit(120)->placeholder('—'),
            TextColumn::make('en')->label('Anglais modifié')->searchable()->wrap()->limit(120)->placeholder('—'),
            IconColumn::make('changed')->label('Modifié')->boolean()
                ->state(fn (SiteText $record) => filled($record->fr) || filled($record->en)),
            TextColumn::make('updated_at')->label('Mis à jour')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
        ])
            ->filters([
                SelectFilter::make('page')->label('Zone du site')
                    ->options(fn () => SiteText::query()->where('in_use', true)->distinct()->orderBy('page')->pluck('page', 'page')->all()),
                TernaryFilter::make('changed')->label('Modifié')
                    ->queries(
                        true: fn (Builder $q) => $q->where(fn ($w) => $w->where('fr', '!=', '')->orWhere('en', '!=', '')),
                        false: fn (Builder $q) => $q->where(fn ($w) => $w->whereNull('fr')->orWhere('fr', ''))->where(fn ($w) => $w->whereNull('en')->orWhere('en', '')),
                    ),
                TernaryFilter::make('in_use')->label('Encore utilisé sur le site')->default(true),
            ])
            ->defaultSort('page')
            ->recordActions([
                EditAction::make(),
                Action::make('restore')->label('Rétablir l\'original')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                    ->visible(fn (SiteText $record) => filled($record->fr) || filled($record->en))
                    ->requiresConfirmation()
                    ->action(function (SiteText $record) {
                        $record->forceFill(['fr' => null, 'en' => null, 'updated_by' => auth()->id()])->save();
                        Notification::make()->title('Texte d\'origine rétabli')->success()->send();
                    }),
            ]);
    }
}
