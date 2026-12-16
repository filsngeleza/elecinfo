<?php

namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Models\PriceItem;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Grille de prix interne : base des lignes de devis. Les prix réels sont saisis par ELECINFO. */
class PriceItemResource extends BaseResource
{
    protected static ?string $model = PriceItem::class;

    protected static ?string $viewPermission = 'price_items.manage';

    protected static ?string $managePermission = 'price_items.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Catalogue et tarifs';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $modelLabel = 'article';

    protected static ?string $navigationLabel = 'Grille de prix';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('code')->label('Code')->required()->maxLength(40)->unique(ignoreRecord: true),
                Select::make('domain')->label('Domaine')->options(Fields::domainOptions())->required(),
                TextInput::make('name')->label('Désignation')->required()->maxLength(190)->columnSpanFull(),
                TextInput::make('unit')->label('Unité')->default('u')->required()->placeholder('u, m, h, forfait…'),
                TextInput::make('unit_price')->label('Prix unitaire HT')->numeric()->minValue(0)->required(),
                Select::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF'])->default('USD'),
                Toggle::make('is_active')->label('Disponible dans les devis')->default(true),
            ])->columns(2),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('code')->label('Code')->searchable()->sortable(),
            TextColumn::make('name')->label('Désignation')->searchable()->wrap(),
            TextColumn::make('domain')->label('Domaine')->formatStateUsing(fn ($state) => domain_label($state)),
            TextColumn::make('unit_price')->label('Prix HT')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr').' / '.$record->unit)->sortable(),
            ToggleColumn::make('is_active')->label('Actif'),
        ])->defaultSort('code')
            ->filters([SelectFilter::make('domain')->label('Domaine')->options(Fields::domainOptions())])
            ->recordActions([EditAction::make()]);
    }
}
