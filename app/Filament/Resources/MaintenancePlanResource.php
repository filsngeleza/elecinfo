<?php

namespace App\Filament\Resources;

use App\Models\Equipment;
use App\Models\MaintenancePlan;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Plans de maintenance préventive par type d'équipement : les ordres de travail sont générés automatiquement. */
class MaintenancePlanResource extends BaseResource
{
    protected static ?string $model = MaintenancePlan::class;

    protected static ?string $viewPermission = 'gmao.view';

    protected static ?string $managePermission = 'gmao.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Maintenance';

    protected static ?string $navigationLabel = 'Plans préventifs';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $modelLabel = 'plan de maintenance';

    protected static ?string $pluralModelLabel = 'plans de maintenance';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('equipment_type')->label('Type d\'équipement')->options(Equipment::TYPES)->required()->disabledOn('edit'),
            TextInput::make('name')->label('Nom du plan')->required()->maxLength(190)->placeholder('Ex. Contrôle semestriel onduleur'),
            TextInput::make('interval_days')->label('Fréquence (jours)')->integer()->minValue(1)->maxValue(1095)->required(),
            TextInput::make('lead_days')->label('Prévenir (jours avant)')->integer()->minValue(0)->maxValue(90)->default(7)->required()
                ->helperText('L\'ordre de travail est créé et le client prévenu ce nombre de jours avant l\'échéance.'),
            TextInput::make('duration_minutes')->label('Durée prévue (minutes)')->integer()->minValue(15),
            Toggle::make('active')->label('Actif')->default(true),
            Textarea::make('checklist')->label('Points de contrôle')->rows(5)->columnSpanFull()->placeholder('Une ligne par point de contrôle'),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Plan')->searchable(),
            TextColumn::make('equipment_type')->label('Type d\'équipement')->formatStateUsing(fn ($state) => Equipment::TYPES[$state] ?? $state),
            TextColumn::make('interval_days')->label('Fréquence')->formatStateUsing(fn ($state) => 'tous les '.$state.' jours'),
            TextColumn::make('states_count')->label('Équipements suivis')->counts('states'),
            IconColumn::make('active')->label('Actif')->boolean(),
        ])->recordActions([EditAction::make()]);
    }
}
