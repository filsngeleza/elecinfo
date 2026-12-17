<?php

namespace App\Filament\Resources;

use App\Models\Client;
use App\Models\MaintenanceContract;
use App\Models\Sequence;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Contrats de maintenance : périmètre, fréquence, SLA, prix (M11). */
class MaintenanceContractResource extends BaseResource
{
    protected static ?string $model = MaintenanceContract::class;

    protected static ?string $viewPermission = 'gmao.view';

    protected static ?string $managePermission = 'gmao.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Maintenance';

    protected static ?string $navigationLabel = 'Contrats';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    protected static ?string $modelLabel = 'contrat de maintenance';

    protected static ?string $pluralModelLabel = 'contrats de maintenance';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Select::make('client_id')->label('Client')->options(fn () => Client::query()->orderBy('name')->pluck('name', 'id'))->searchable()->required()->disabledOn('edit'),
                TextInput::make('title')->label('Intitulé')->required()->maxLength(190),
                Select::make('status')->label('Statut')->options(MaintenanceContract::STATUSES)->default('active')->required(),
                DatePicker::make('starts_on')->label('Début')->native(false)->required(),
                DatePicker::make('ends_on')->label('Fin')->native(false)->after('starts_on'),
                Select::make('visit_frequency')->label('Visites préventives')->options(MaintenanceContract::FREQUENCIES)->default('quarterly')->required(),
                TextInput::make('response_hours')->label('SLA : arrivée sous (heures)')->integer()->minValue(1)->maxValue(720)->required(),
                TextInput::make('resolution_hours')->label('SLA : remise en service sous (heures)')->integer()->minValue(1)->maxValue(2160),
                TextInput::make('price')->label('Prix')->numeric()->minValue(0),
                Select::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF'])->default('USD'),
                Select::make('billing_period')->label('Facturation')->options(MaintenanceContract::BILLING)->default('annual'),
                Textarea::make('scope')->label('Périmètre (équipements, prestations incluses et exclues)')->rows(3)->columnSpanFull(),
            ])->columns(3),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('reference')->label('Référence')->weight('bold'),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => MaintenanceContract::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['active' => 'success', 'suspended' => 'warning'][$state] ?? 'gray'),
                TextEntry::make('client.name')->label('Client'),
                TextEntry::make('title')->label('Intitulé'),
                TextEntry::make('starts_on')->label('Période')->state(fn ($record) => $record->starts_on->format('d/m/Y').' → '.($record->ends_on?->format('d/m/Y') ?? 'sans fin')),
                TextEntry::make('sla')->label('SLA')->state(fn ($record) => $record->slaSummary()),
                TextEntry::make('visit_frequency')->label('Visites')->formatStateUsing(fn ($state) => MaintenanceContract::FREQUENCIES[$state] ?? $state),
                TextEntry::make('price')->label('Prix')->placeholder('—')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr').' · facturation '.mb_strtolower(MaintenanceContract::BILLING[$record->billing_period] ?? '')),
                TextEntry::make('scope')->label('Périmètre')->placeholder('—')->columnSpanFull(),
            ])->columns(4),
            Section::make('Équipements couverts')->schema([
                RepeatableEntry::make('equipment')->hiddenLabel()->schema([
                    TextEntry::make('code')->label('Code')->url(fn ($record) => EquipmentResource::getUrl('view', ['record' => $record])),
                    TextEntry::make('name')->label('Équipement'),
                    TextEntry::make('site.name')->label('Site'),
                ])->columns(3),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('client')->withCount('equipment'))->columns([
            TextColumn::make('reference')->label('Référence')->searchable(['reference', 'title'])->weight('bold'),
            TextColumn::make('client.name')->label('Client')->searchable()->description(fn ($record) => $record->title),
            TextColumn::make('response_hours')->label('SLA arrivée')->formatStateUsing(fn ($state) => $state.' h'),
            TextColumn::make('equipment_count')->label('Équipements'),
            TextColumn::make('ends_on')->label('Fin')->date('d/m/Y')->placeholder('—'),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => MaintenanceContract::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['active' => 'success', 'suspended' => 'warning'][$state] ?? 'gray'),
        ])->defaultSort('id', 'desc')
            ->filters([SelectFilter::make('status')->label('Statut')->options(MaintenanceContract::STATUSES)])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function nextReference(): string
    {
        return Sequence::next('maintenance_contract', 'CTR');
    }
}
