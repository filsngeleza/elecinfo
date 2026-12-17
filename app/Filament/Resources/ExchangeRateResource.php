<?php

namespace App\Filament\Resources;

use App\Models\ExchangeRate;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/** Taux de change USD/CDF datés. Chaque document émis garde le taux en vigueur à sa date. */
class ExchangeRateResource extends BaseResource
{
    protected static ?string $model = ExchangeRate::class;

    protected static ?string $viewPermission = 'finance.view';

    protected static ?string $managePermission = 'finance.rates';

    protected static string|\UnitEnum|null $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Taux de change';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $modelLabel = 'taux de change';

    protected static ?string $pluralModelLabel = 'taux de change';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Hidden::make('currency')->default('CDF'),
            DatePicker::make('rate_date')->label('Date')->native(false)->default(today(config('elecinfo.timezone')))->required()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('currency', 'CDF')),
            TextInput::make('rate')->label('CDF pour 1 USD')->numeric()->minValue(1)->required(),
            TextInput::make('source')->label('Source')->maxLength(120)->placeholder('Ex. Banque centrale du Congo, taux indicatif'),
            Hidden::make('user_id')->default(fn () => auth()->id()),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('rate_date')->label('Date')->date('d/m/Y')->sortable(),
            TextColumn::make('rate')->label('CDF pour 1 USD')->formatStateUsing(fn ($state) => num((float) $state, 2)),
            TextColumn::make('source')->label('Source')->placeholder('—'),
        ])->defaultSort('rate_date', 'desc')->recordActions([EditAction::make()]);
    }
}
