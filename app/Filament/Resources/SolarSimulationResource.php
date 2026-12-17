<?php

namespace App\Filament\Resources;

use App\Models\SolarSimulation;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Simulations solaires enregistrées (lecture seule) : utiles pour préparer la visite et le devis. */
class SolarSimulationResource extends BaseResource
{
    protected static ?string $model = SolarSimulation::class;

    protected static ?string $viewPermission = 'simulations.view';

    protected static ?string $managePermission = null;

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes et clients';


    protected static ?string $navigationLabel = 'Simulations solaires';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-sun';

    protected static ?string $modelLabel = 'simulation solaire';

    protected static ?string $pluralModelLabel = 'simulations solaires';

    protected static ?int $navigationSort = 7;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        $r = fn (string $k) => fn ($record) => data_get($record->results, $k);

        return $schema->components([
            Section::make('Résultat')->schema([
                TextEntry::make('client.name')->label('Client')->placeholder('Anonyme (non transmise)'),
                TextEntry::make('created_at')->label('Date')->dateTime('d/m/Y H:i', config('elecinfo.timezone')),
                TextEntry::make('daily')->label('Consommation / jour')->state(fn ($record) => num(data_get($record->results, 'daily_kwh'), 2, 'fr').' kWh'),
                TextEntry::make('night')->label('dont nuit')->state(fn ($record) => num(data_get($record->results, 'night_kwh'), 2, 'fr').' kWh'),
                TextEntry::make('pv')->label('Panneaux')->state(fn ($record) => data_get($record->results, 'panels').' × '.data_get($record->results, 'panel_wp').' Wc = '.num(data_get($record->results, 'installed_wp'), 0, 'fr').' Wc'),
                TextEntry::make('battery')->label('Batteries')->state(fn ($record) => num(data_get($record->results, 'battery_kwh'), 2, 'fr').' kWh ('.data_get($record->results, 'battery_type').', '.data_get($record->results, 'battery_ah').' Ah sous '.data_get($record->results, 'system_voltage').' V)'),
                TextEntry::make('inverter')->label('Onduleur')->state(fn ($record) => data_get($record->results, 'inverter_kva').' kVA'),
                TextEntry::make('autonomy')->label('Autonomie demandée')->state(fn ($record) => data_get($record->results, 'autonomy_days').' jour(s)'),
                TextEntry::make('budget')->label('Budget indicatif')->state(fn ($record) => ($b = data_get($record->results, 'budget')) ? money($b['min'], 'USD', 'fr').' à '.money($b['max'], 'USD', 'fr') : 'Non calculé (prix non renseignés)'),
            ])->columns(3),
            Section::make('Appareils')->schema([
                RepeatableEntry::make('results.lines')->hiddenLabel()->schema([
                    TextEntry::make('name')->label('Appareil')->columnSpan(2),
                    TextEntry::make('watts')->label('W'),
                    TextEntry::make('qty')->label('Qté'),
                    TextEntry::make('hours_day')->label('h jour'),
                    TextEntry::make('hours_night')->label('h nuit'),
                    TextEntry::make('wh')->label('Wh / jour'),
                ])->columns(7),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('Date')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->sortable(),
            TextColumn::make('client.name')->label('Client')->placeholder('Anonyme'),
            TextColumn::make('daily')->label('kWh / jour')->state(fn ($record) => num(data_get($record->results, 'daily_kwh'), 2, 'fr')),
            TextColumn::make('pv')->label('Wc installés')->state(fn ($record) => num(data_get($record->results, 'installed_wp'), 0, 'fr')),
            TextColumn::make('inv')->label('Onduleur')->state(fn ($record) => data_get($record->results, 'inverter_kva').' kVA'),
        ])->defaultSort('created_at', 'desc')->recordActions([ViewAction::make()]);
    }
}
