<?php

namespace App\Filament\Resources;

use App\Models\DiscountCode;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Codes de réduction : pourcentage ou montant, dates de validité, plafond, nombre d'utilisations (M06). */
class DiscountCodeResource extends BaseResource
{
    protected static ?string $model = DiscountCode::class;

    protected static ?string $viewPermission = 'shop.view';

    protected static ?string $managePermission = 'shop.pricing';

    protected static string|\UnitEnum|null $navigationGroup = 'Boutique';

    protected static ?string $navigationLabel = 'Codes de réduction';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-ticket';

    protected static ?string $modelLabel = 'code de réduction';

    protected static ?string $pluralModelLabel = 'codes de réduction';

    protected static ?int $navigationSort = 4;

    public static function canDelete(Model $record): bool
    {
        return (int) $record->uses === 0 && parent::canDelete($record); // un code déjà utilisé se désactive
    }

    public static function form(Schema $schema): Schema
    {
        $tz = config('elecinfo.timezone');

        return $schema->components([
            Section::make()->schema([
                TextInput::make('code')->label('Code')->required()->maxLength(40)->alphaDash()->unique(ignoreRecord: true)->dehydrateStateUsing(fn ($state) => mb_strtoupper(trim((string) $state))),
                Select::make('type')->label('Type')->options(['percent' => 'Pourcentage', 'fixed' => 'Montant fixe (USD)'])->required()->default('percent')->live(),
                TextInput::make('value')->label('Valeur')->numeric()->required()->minValue(0.01)->maxValue(fn ($get) => $get('type') === 'percent' ? 100 : null),
                TextInput::make('max_discount')->label('Plafond de la réduction (USD)')->numeric()->minValue(0),
                TextInput::make('min_order')->label('Minimum d\'achat (USD)')->numeric()->minValue(0),
                TextInput::make('max_uses')->label('Nombre maximal d\'utilisations')->numeric()->integer()->minValue(1)->helperText('Vide : illimité.'),
                DateTimePicker::make('starts_at')->label('Valable à partir du')->seconds(false)->timezone($tz)->native(false),
                DateTimePicker::make('ends_at')->label('Valable jusqu\'au')->seconds(false)->timezone($tz)->native(false)->after('starts_at'),
                Toggle::make('active')->label('Actif')->default(true),
            ])->columns(3),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('code')->label('Code')->searchable()->weight('bold')->copyable(),
            TextColumn::make('value')->label('Réduction')->formatStateUsing(fn ($state, DiscountCode $record) => $record->type === 'percent' ? num((float) $state, 0, 'fr').' %' : money((float) $state, 'USD')),
            TextColumn::make('uses')->label('Utilisations')->formatStateUsing(fn ($state, DiscountCode $record) => $state.($record->max_uses ? ' / '.$record->max_uses : '')),
            TextColumn::make('ends_at')->label('Fin')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->placeholder('—'),
            IconColumn::make('active')->label('Actif')->boolean(),
        ])->defaultSort('created_at', 'desc')->recordActions([EditAction::make()]);
    }
}
