<?php

namespace App\Filament\Resources;

use App\Models\Client;
use App\Models\ClientSite;
use App\Models\Equipment;
use App\Models\EquipmentFailure;
use App\Models\MaintenanceContract;
use App\Models\Ticket;
use App\Services\MaintenanceService;
use App\Support\BrandedPdf;
use App\Support\QrCode;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

/** Registre des équipements installés chez les clients (M11). */
class EquipmentResource extends BaseResource
{
    protected static ?string $model = Equipment::class;

    protected static ?string $viewPermission = 'gmao.view';

    protected static ?string $managePermission = 'gmao.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Maintenance';

    protected static ?string $navigationLabel = 'Équipements';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cpu-chip';

    protected static ?string $modelLabel = 'équipement';

    protected static ?string $slug = 'equipment';

    protected static ?int $navigationSort = 1;

    public const STATUS_COLORS = ['in_service' => 'success', 'down' => 'danger', 'decommissioned' => 'gray'];

    public static function getNavigationBadge(): ?string
    {
        $n = Equipment::query()->where('status', 'down')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Équipements en panne';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Rattachement')->schema([
                Select::make('client_id')->label('Client')->options(fn () => Client::query()->orderBy('name')->pluck('name', 'id'))->searchable()->required()->live()->disabledOn('edit'),
                Select::make('client_site_id')->label('Site')->required()->disabledOn('edit')
                    ->options(fn (Get $get) => ClientSite::query()->where('client_id', $get('client_id'))->pluck('name', 'id'))
                    ->helperText('Ajoutez d\'abord le site sur la fiche du client s\'il n\'existe pas.'),
                Select::make('maintenance_contract_id')->label('Contrat de maintenance')->placeholder('Aucun')
                    ->options(fn (Get $get) => MaintenanceContract::query()->where('client_id', $get('client_id'))->get()->mapWithKeys(fn ($c) => [$c->id => $c->reference.' — '.$c->title])),
                TextInput::make('location')->label('Emplacement sur le site')->maxLength(190)->placeholder('Ex. local technique, 1er étage'),
            ])->columns(2),
            Section::make('Équipement')->schema([
                Select::make('type')->label('Type')->options(Equipment::TYPES)->required()->disabledOn('edit'),
                TextInput::make('name')->label('Désignation')->required()->maxLength(190),
                TextInput::make('brand')->label('Marque')->maxLength(80),
                TextInput::make('model')->label('Modèle')->maxLength(120),
                TextInput::make('serial_number')->label('N° de série')->maxLength(120),
                Select::make('status')->label('État')->options(Equipment::STATUSES)->default('in_service')->required()->visibleOn('edit'),
                Textarea::make('specifications')->label('Caractéristiques')->rows(3)->columnSpanFull(),
            ])->columns(3),
            Section::make('Dates et garanties')->schema([
                DatePicker::make('installed_on')->label('Mise en service')->native(false),
                DatePicker::make('manufacturer_warranty_until')->label('Garantie fabricant jusqu\'au')->native(false),
                DatePicker::make('elecinfo_warranty_until')->label('Garantie ELECINFO jusqu\'au')->native(false),
            ])->columns(3)->description('Une alerte est envoyée au responsable technique 30 jours avant la fin de chaque garantie.'),
            Textarea::make('notes')->label('Notes')->rows(2),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('code')->label('Code')->weight('bold'),
                TextEntry::make('status')->label('État')->badge()->formatStateUsing(fn ($state) => Equipment::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                TextEntry::make('type')->label('Type')->formatStateUsing(fn ($state) => Equipment::TYPES[$state] ?? $state),
                TextEntry::make('client.name')->label('Client')->url(fn ($record) => ClientResource::getUrl('view', ['record' => $record->client_id])),
                TextEntry::make('site.name')->label('Site')->suffix(fn ($record) => $record->location ? ' · '.$record->location : ''),
                TextEntry::make('brand')->label('Marque / modèle')->state(fn ($record) => trim($record->brand.' '.$record->model) ?: '—'),
                TextEntry::make('serial_number')->label('N° de série')->placeholder('—'),
                TextEntry::make('installed_on')->label('Mise en service')->date('d/m/Y')->placeholder('—'),
                TextEntry::make('manufacturer_warranty_until')->label('Garantie fabricant')->date('d/m/Y')->placeholder('—')
                    ->color(fn ($state) => $state && $state->isPast() ? 'danger' : null),
                TextEntry::make('elecinfo_warranty_until')->label('Garantie ELECINFO')->date('d/m/Y')->placeholder('—')
                    ->color(fn ($state) => $state && $state->isPast() ? 'danger' : null),
                TextEntry::make('specifications')->label('Caractéristiques')->placeholder('—')->columnSpan(2),
            ])->columns(4),
            Section::make('Contrat et SLA')->schema([
                TextEntry::make('contract.reference')->label('Contrat')->placeholder('Aucun contrat')
                    ->formatStateUsing(fn ($state, $record) => $state.' · '.$record->contract->title.($record->activeContract() ? '' : ' (hors période ou inactif)'))
                    ->url(fn ($record) => $record->maintenance_contract_id ? MaintenanceContractResource::getUrl('view', ['record' => $record->maintenance_contract_id]) : null),
                TextEntry::make('sla')->label('Engagements de service')->state(fn (Equipment $record) => $record->activeContract()?->slaSummary() ?? 'Délais standard selon la priorité de l\'intervention'),
            ])->columns(2),
            Section::make('Étiquette')->schema([
                TextEntry::make('qr')->hiddenLabel()->state(fn (Equipment $record) => new HtmlString('<div style="display:flex;gap:1rem;align-items:center"><div style="width:120px;background:#fff;padding:4px">'.QrCode::svg($record->scanUrl(), 120).'</div><div style="font-size:.85rem;opacity:.8">Le scan ouvre la fiche de l\'équipement, pour les seules personnes autorisées.</div></div>')),
            ])->collapsed(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['client', 'site', 'contract']))->columns([
            TextColumn::make('code')->label('Code')->searchable(['code', 'name', 'serial_number'])->weight('bold'),
            TextColumn::make('name')->label('Équipement')->description(fn ($record) => Equipment::TYPES[$record->type] ?? $record->type),
            TextColumn::make('client.name')->label('Client')->searchable()->description(fn ($record) => $record->site?->name),
            TextColumn::make('status')->label('État')->badge()->formatStateUsing(fn ($state) => Equipment::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
            TextColumn::make('contract.reference')->label('Contrat')->placeholder('—'),
            TextColumn::make('elecinfo_warranty_until')->label('Garantie ELECINFO')->date('d/m/Y')->placeholder('—')->toggleable(),
        ])->defaultSort('code')
            ->filters([
                SelectFilter::make('type')->label('Type')->options(Equipment::TYPES),
                SelectFilter::make('status')->label('État')->options(Equipment::STATUSES),
                SelectFilter::make('client_id')->label('Client')->relationship('client', 'name')->searchable(),
                Filter::make('warranty_soon')->label('Garantie se terminant sous 30 jours')->query(fn (Builder $query) => $query->where(function ($q) {
                    $today = today(config('elecinfo.timezone'));
                    foreach (['manufacturer_warranty_until', 'elecinfo_warranty_until'] as $col) {
                        $q->orWhere(fn ($w) => $w->whereDate($col, '>=', $today)->whereDate($col, '<=', $today->copy()->addDays(30)));
                    }
                })),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->toolbarActions([
                BulkAction::make('labels')->label('Imprimer les étiquettes QR')->icon('heroicon-o-qr-code')
                    ->action(fn (Collection $records) => self::labelsDownload($records)),
            ]);
    }

    public static function labelsDownload(iterable $records)
    {
        $items = collect($records)->map(fn (Equipment $e) => ['eq' => $e->loadMissing(['client', 'site']), 'qr' => QrCode::dataUri($e->scanUrl(), 150)]);
        $pdf = BrandedPdf::render('pdf.equipment-labels', ['items' => $items]);

        return response()->streamDownload(fn () => print ($pdf), 'ELECINFO_etiquettes_QR.pdf', ['Content-Type' => 'application/pdf']);
    }

    public static function getRelations(): array
    {
        return [
            EquipmentResource\RelationManagers\TicketsRelationManager::class,
            EquipmentResource\RelationManagers\FailuresRelationManager::class,
            EquipmentResource\RelationManagers\PlanStatesRelationManager::class,
            EquipmentResource\RelationManagers\PartsRelationManager::class,
        ];
    }

    public static function lifecycleActions(): array
    {
        return [
            EditAction::make(),
            Action::make('failure')->label('Signaler une panne')->icon('heroicon-o-exclamation-triangle')->color('danger')
                ->visible(fn (Equipment $record) => $record->status !== 'decommissioned' && auth()->user()->can('tickets.manage'))
                ->schema([
                    Select::make('priority')->label('Priorité')->options(Ticket::PRIORITIES)->default('high')->required(),
                    Select::make('cause')->label('Cause supposée')->options(EquipmentFailure::CAUSES),
                    Textarea::make('description')->label('Description de la panne')->required()->rows(3),
                ])
                ->modalDescription('Crée un ordre de travail correctif (intervention) soumis au SLA du contrat, et ouvre la période d\'indisponibilité.')
                ->action(function (Equipment $record, array $data, $livewire) {
                    $ticket = InvoiceResource::run(fn () => app(MaintenanceService::class)->reportFailure($record, $data['description'], $data['priority'], auth()->user(), $data['cause'] ?? null), 'Ordre de travail créé.');
                    if ($ticket) {
                        $livewire->redirect(TicketResource::getUrl('view', ['record' => $ticket]));
                    }
                }),
            Action::make('label')->label('Étiquette QR')->icon('heroicon-o-qr-code')->color('gray')
                ->action(fn (Equipment $record) => self::labelsDownload([$record])),
        ];
    }
}
