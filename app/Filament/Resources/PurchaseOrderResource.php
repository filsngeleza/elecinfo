<?php

namespace App\Filament\Resources;

use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockItem;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Services\PurchaseService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Bons de commande fournisseurs (M07) : BC-AAAA-NNNN, PDF au modèle ELECINFO, réceptions totales ou partielles. */
class PurchaseOrderResource extends BaseResource
{
    protected static ?string $model = PurchaseOrder::class;

    protected static ?string $viewPermission = 'stock.view';

    protected static ?string $managePermission = 'purchases.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Achats';

    protected static ?string $navigationLabel = 'Bons de commande';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';

    protected static ?string $modelLabel = 'bon de commande';

    protected static ?string $pluralModelLabel = 'bons de commande';

    protected static ?int $navigationSort = 3;

    public const STATUS_COLORS = ['draft' => 'gray', 'issued' => 'info', 'partially_received' => 'warning', 'received' => 'success', 'cancelled' => 'danger'];

    public static function canEdit(Model $record): bool
    {
        return $record->status === 'draft' && parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record);
    }

    public static function form(Schema $schema): Schema
    {
        $fill = function (Get $get, Set $set, $state) {
            $item = $state ? StockItem::query()->find($state) : null;
            if (! $item) {
                return;
            }
            $set('description', $item->sku.' — '.$item->name);
            $set('unit', $item->unit);
            $price = $item->suppliers()->whereKey($get('../../supplier_id'))->first()?->pivot?->unit_price;
            if ($price !== null) {
                $set('unit_price', (float) $price);
            }
        };

        return $schema->components([
            Section::make()->schema([
                Select::make('supplier_id')->label('Fournisseur')->options(fn () => Supplier::query()->where('active', true)->orderBy('name')->pluck('name', 'id'))
                    ->searchable()->required()->live()
                    ->afterStateUpdated(fn ($state, Set $set) => $set('currency', Supplier::query()->find($state)?->currency ?? 'USD')),
                Select::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF'])->default('USD')->required(),
                DatePicker::make('expected_on')->label('Livraison promise le')->native(false)->helperText('Sert au calcul du taux de livraison à l\'heure.'),
                Select::make('project_id')->label('Projet')->searchable()
                    ->options(fn () => Project::query()->where('status', '!=', 'closed')->orderByDesc('id')->get()->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$p->title])),
                TextInput::make('delivery_address')->label('Lieu de livraison')->maxLength(190)->placeholder('Par défaut : adresse d\'ELECINFO')->columnSpan(2),
                Textarea::make('notes')->label('Remarques pour le fournisseur')->rows(2)->columnSpanFull(),
            ])->columns(2),
            Section::make('Lignes')->schema([
                Repeater::make('items')->relationship()->hiddenLabel()->orderColumn('position')->defaultItems(1)->minItems(1)
                    ->schema([
                        Select::make('stock_item_id')->label('Article')->searchable()->live()->afterStateUpdated($fill)
                            ->options(fn () => StockItem::query()->where('active', true)->orderBy('name')->get()->mapWithKeys(fn ($i) => [$i->id => $i->sku.' — '.$i->name]))
                            ->helperText('Laissez vide pour un achat hors stock (service, frais).')->columnSpan(2),
                        TextInput::make('description')->label('Désignation')->required()->maxLength(190)->columnSpan(2),
                        TextInput::make('quantity')->label('Qté')->numeric()->minValue(0.01)->default(1)->required(),
                        TextInput::make('unit')->label('Unité')->default('u')->maxLength(20),
                        TextInput::make('unit_price')->label('Prix unitaire')->numeric()->minValue(0)->required(),
                    ])->columns(7),
            ]),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('number')->label('Numéro')->weight('bold')->placeholder('Attribué à l\'émission'),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => PurchaseOrder::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                TextEntry::make('supplier.name')->label('Fournisseur'),
                TextEntry::make('total')->label('Total')->formatStateUsing(fn ($state, $record) => money((float) $state, $record->currency, 'fr')),
                TextEntry::make('expected_on')->label('Livraison promise')->date('d/m/Y')->placeholder('—'),
                TextEntry::make('received_at')->label('Reçu complètement le')->dateTime('d/m/Y', config('elecinfo.timezone'))->placeholder('—'),
                TextEntry::make('request.reference')->label('Demande d\'achat')->placeholder('—'),
                TextEntry::make('project.code')->label('Projet')->placeholder('—'),
            ])->columns(4),
            Section::make('Lignes')->schema([
                RepeatableEntry::make('items')->hiddenLabel()->schema([
                    TextEntry::make('description')->label('Désignation')->columnSpan(2),
                    TextEntry::make('quantity')->label('Commandé')->formatStateUsing(fn ($state, $record) => num((float) $state, 2, 'fr').' '.$record->unit),
                    TextEntry::make('received_qty')->label('Reçu')->formatStateUsing(fn ($state) => num((float) $state, 2, 'fr')),
                    TextEntry::make('remaining')->label('Reliquat')->state(fn (PurchaseOrderItem $record) => num($record->remaining(), 2, 'fr'))->color(fn (PurchaseOrderItem $record) => $record->remaining() > 0 ? 'warning' : 'success'),
                    TextEntry::make('unit_price')->label('Prix unitaire')->formatStateUsing(fn ($state, $record) => money((float) $state, $record->order->currency, 'fr')),
                ])->columns(6),
            ]),
            Section::make('Réceptions')->schema([
                RepeatableEntry::make('receipts')->hiddenLabel()->schema([
                    TextEntry::make('reference')->label('Réception'),
                    TextEntry::make('received_on')->label('Date')->date('d/m/Y'),
                    TextEntry::make('delivery_note_ref')->label('BL fournisseur')->placeholder('—'),
                    TextEntry::make('detail')->label('Détail')->columnSpan(3)->state(fn ($record) => $record->items->map(fn ($i) => $i->orderItem->description.' : '.num((float) $i->quantity, 2, 'fr').' acceptée(s)'.((float) $i->rejected_qty > 0 ? ', '.num((float) $i->rejected_qty, 2, 'fr').' refusée(s) ('.$i->rejection_reason.')' : ''))->implode(' · ')),
                ])->columns(6),
            ])->visible(fn (PurchaseOrder $record) => $record->receipts()->exists()),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('supplier'))->columns([
            TextColumn::make('number')->label('Numéro')->placeholder('Brouillon')->searchable()->weight('bold'),
            TextColumn::make('supplier.name')->label('Fournisseur')->searchable(),
            TextColumn::make('total')->label('Total')->formatStateUsing(fn ($state, $record) => money((float) $state, $record->currency, 'fr'))->alignEnd(),
            TextColumn::make('expected_on')->label('Livraison promise')->date('d/m/Y')->placeholder('—')->sortable(),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => PurchaseOrder::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
            TextColumn::make('created_at')->label('Créé le')->date('d/m/Y')->sortable(),
        ])->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Statut')->options(PurchaseOrder::STATUSES),
                SelectFilter::make('supplier_id')->label('Fournisseur')->relationship('supplier', 'name'),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function lifecycleActions(): array
    {
        $svc = fn () => app(PurchaseService::class);
        $manage = fn () => auth()->user()->can('purchases.manage');

        return [
            EditAction::make(),
            Action::make('issue')->label('Émettre')->icon('heroicon-o-paper-airplane')->color('primary')
                ->visible(fn (PurchaseOrder $record) => $record->status === 'draft' && $manage())
                ->requiresConfirmation()->modalDescription('Le numéro BC est attribué et les lignes ne sont plus modifiables.')
                ->action(fn (PurchaseOrder $record) => InvoiceResource::run(fn () => $svc()->issue($record, auth()->user()), 'Bon de commande émis.')),
            Action::make('pdf')->label('PDF')->icon('heroicon-o-document-arrow-down')->color('gray')
                ->action(fn (PurchaseOrder $record) => response()->streamDownload(fn () => print ($svc()->pdf($record)), 'ELECINFO_'.($record->number ?? 'BC-brouillon-'.$record->id).'.pdf', ['Content-Type' => 'application/pdf'])),
            Action::make('receive')->label('Réceptionner')->icon('heroicon-o-inbox-arrow-down')->color('success')
                ->visible(fn (PurchaseOrder $record) => $record->isOpen() && $manage())
                ->modalWidth('4xl')
                ->schema(fn (PurchaseOrder $record) => [
                    Select::make('location')->label('Emplacement de réception')->options(fn () => StockLocation::options())->default(fn () => StockLocation::default()?->id)->required(),
                    TextInput::make('delivery_ref')->label('N° du bon de livraison fournisseur')->maxLength(100),
                    ...$record->items()->with('item')->get()->filter(fn ($i) => $i->remaining() > 0)->map(fn (PurchaseOrderItem $i) => Fieldset::make($i->description.' · reste '.num($i->remaining(), 2, 'fr').' '.$i->unit)->schema([
                        TextInput::make("lines.{$i->id}.quantity")->label('Acceptée')->numeric()->minValue(0)->maxValue($i->remaining())->default($i->remaining()),
                        TextInput::make("lines.{$i->id}.rejected")->label('Refusée au contrôle')->numeric()->minValue(0)->default(0),
                        TextInput::make("lines.{$i->id}.reason")->label('Motif du refus')->maxLength(190),
                        Textarea::make("lines.{$i->id}.serials")->label('Numéros de série acceptés (un par ligne)')->rows(2)->visible((bool) $i->item?->serial_tracked)->columnSpanFull(),
                    ])->columns(3))->values()->all(),
                    Textarea::make('notes')->label('Observations')->rows(2),
                ])
                ->action(function (PurchaseOrder $record, array $data) use ($svc) {
                    $lines = collect($data['lines'] ?? [])->map(fn ($l) => [...$l, 'serials' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($l['serials'] ?? '')))))])->all();
                    InvoiceResource::run(fn () => $svc()->receive($record, $lines, StockLocation::query()->findOrFail($data['location']), auth()->user(), $data['delivery_ref'] ?? null, $data['notes'] ?? null), 'Réception enregistrée, stock mis à jour.');
                }),
            Action::make('cancel')->label('Annuler')->icon('heroicon-o-x-circle')->color('danger')
                ->visible(fn (PurchaseOrder $record) => in_array($record->status, ['draft', 'issued'], true) && $manage())
                ->requiresConfirmation()
                ->action(fn (PurchaseOrder $record) => InvoiceResource::run(fn () => $svc()->cancel($record, auth()->user()), 'Bon de commande annulé.')),
        ];
    }
}
