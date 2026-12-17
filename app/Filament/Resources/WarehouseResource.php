<?php

namespace App\Filament\Resources;

use App\Models\Warehouse;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Entrepôts et emplacements (M07). */
class WarehouseResource extends BaseResource
{
    protected static ?string $model = Warehouse::class;

    protected static ?string $viewPermission = 'stock.view';

    protected static ?string $managePermission = 'stock.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Stocks';

    protected static ?string $navigationLabel = 'Entrepôts';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $modelLabel = 'entrepôt';

    protected static ?int $navigationSort = 6;

    public static function canDelete(Model $record): bool
    {
        return false; // désactiver plutôt : les mouvements passés restent rattachés à leurs emplacements
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('code')->label('Code')->required()->maxLength(20)->unique(ignoreRecord: true),
                TextInput::make('name')->label('Nom')->required()->maxLength(190),
                TextInput::make('address')->label('Adresse')->maxLength(190),
                Toggle::make('active')->label('Actif')->default(true),
            ])->columns(2),
            Section::make('Emplacements')->schema([
                Repeater::make('locations')->relationship()->hiddenLabel()->defaultItems(1)->minItems(1)
                    ->schema([
                        TextInput::make('code')->label('Code')->required()->maxLength(30)->distinct(),
                        TextInput::make('name')->label('Description')->maxLength(190),
                        Toggle::make('is_default')->label('Emplacement par défaut')->helperText('Utilisé pour les sorties automatiques (matériel d\'intervention).'),
                    ])->columns(3)->deletable(false)->itemLabel(fn (array $state) => $state['code'] ?? null),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('code')->label('Code')->searchable()->weight('bold'),
            TextColumn::make('name')->label('Nom')->searchable(),
            TextColumn::make('address')->label('Adresse')->placeholder('—'),
            TextColumn::make('locations_count')->label('Emplacements')->counts('locations'),
            IconColumn::make('active')->label('Actif')->boolean(),
        ])->recordActions([EditAction::make()]);
    }
}
