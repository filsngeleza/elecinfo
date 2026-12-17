<?php

namespace App\Filament\Resources;

use App\Models\PriceItem;
use App\Models\Product;
use App\Models\Project;
use App\Models\StockItem;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\Ticket;
use App\Services\StockService;
use App\Support\BrandedPdf;
use App\Support\QrCode;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/** Articles de stock (M07) : quantités par emplacement, réservations, mouvements, fournisseurs, QR code. */
class StockItemResource extends BaseResource
{
    protected static ?string $model = StockItem::class;

    protected static ?string $viewPermission = 'stock.view';

    protected static ?string $managePermission = 'stock.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Stocks';

    protected static ?string $navigationLabel = 'Articles';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?string $modelLabel = 'article';

    protected static ?int $navigationSort = 1;

    /** Un article ne se supprime pas : son historique de mouvements est conservé (le désactiver). */
    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = StockItem::query()->whereNotNull('low_stock_alerted_on')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Articles sous le seuil';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Article')->schema([
                TextInput::make('sku')->label('Référence interne')->required()->maxLength(60)->unique(ignoreRecord: true),
                TextInput::make('name')->label('Désignation')->required()->maxLength(190)->columnSpan(2),
                Select::make('category')->label('Catégorie')->options(StockItem::CATEGORIES)->required(),
                TextInput::make('brand')->label('Marque')->maxLength(80),
                TextInput::make('unit')->label('Unité')->default('u')->required()->maxLength(20),
                Toggle::make('serial_tracked')->label('Suivi par numéro de série')->helperText('Pour les équipements garantis : chaque entrée et sortie exige les numéros.')->disabledOn('edit'),
                Toggle::make('active')->label('Actif')->default(true),
            ])->columns(3),
            Section::make('Réapprovisionnement')->schema([
                TextInput::make('min_qty')->label('Seuil d\'alerte')->numeric()->minValue(0)->default(0)->helperText('Sous ce disponible, le gestionnaire est alerté et une commande est suggérée.'),
                TextInput::make('reorder_qty')->label('Quantité de réapprovisionnement')->numeric()->minValue(0)->default(0),
            ])->columns(2),
            Section::make('Liens')->schema([
                Select::make('price_item_id')->label('Ligne du bordereau de prix')->searchable()
                    ->options(fn () => PriceItem::query()->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$p->name]))
                    ->helperText('Le matériel déclaré par les techniciens sur cette ligne sort de cet article à sa validation.'),
                Select::make('product_id')->label('Fiche du catalogue')->searchable()
                    ->options(fn () => Product::query()->get()->mapWithKeys(fn ($p) => [$p->id => ($p->sku ? $p->sku.' — ' : '').$p->translate('name', 'fr')])),
            ])->columns(2),
            Textarea::make('notes')->label('Notes')->rows(2),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        $q = fn (StockItem $r, float $v) => num($v, fmod($v, 1) ? 2 : 0, 'fr').' '.$r->unit;

        return $schema->components([
            Section::make()->schema([
                TextEntry::make('sku')->label('Référence')->weight('bold'),
                TextEntry::make('category')->label('Catégorie')->formatStateUsing(fn ($state) => StockItem::CATEGORIES[$state] ?? $state),
                TextEntry::make('brand')->label('Marque')->placeholder('—'),
                TextEntry::make('serial_tracked')->label('Numéros de série')->formatStateUsing(fn ($state) => $state ? 'Suivis' : 'Non suivis'),
                TextEntry::make('physical')->label('Stock physique')->state(fn (StockItem $record) => $q($record, $record->physical())),
                TextEntry::make('reserved')->label('Réservé')->state(fn (StockItem $record) => $q($record, $record->reserved())),
                TextEntry::make('available')->label('Disponible')->weight('bold')->state(fn (StockItem $record) => $q($record, $record->available()))
                    ->color(fn (StockItem $record) => $record->isLow() ? 'danger' : 'success'),
                TextEntry::make('min_qty')->label('Seuil / réappro.')->state(fn (StockItem $record) => $q($record, (float) $record->min_qty).' / '.$q($record, (float) $record->reorder_qty)),
                TextEntry::make('avg_cost')->label('Coût moyen pondéré')->formatStateUsing(fn ($state) => money((float) $state, 'USD', 'fr')),
                TextEntry::make('value')->label('Valeur du stock')->state(fn (StockItem $record) => money(round($record->physical() * (float) $record->avg_cost, 2), 'USD', 'fr')),
                TextEntry::make('priceItem.code')->label('Bordereau')->placeholder('—'),
                TextEntry::make('levels')->label('Par emplacement')->columnSpanFull()->state(fn (StockItem $record) => $record->levels()->with('location.warehouse')->where('quantity', '!=', 0)->get()
                    ->map(fn ($l) => $l->location->label().' : '.$q($record, (float) $l->quantity))->implode(' · ') ?: 'Aucun stock'),
            ])->columns(4),
            Section::make('Étiquette')->schema([
                TextEntry::make('qr')->hiddenLabel()->state(fn (StockItem $record) => new HtmlString('<div style="display:flex;gap:1rem;align-items:center"><div style="width:110px;background:#fff;padding:4px">'.QrCode::svg($record->scanUrl(), 110).'</div><div style="font-size:.85rem;opacity:.8">Scanné avec l\'appareil photo du téléphone, le QR code ouvre cette fiche (connexion et droit « stocks » requis).</div></div>')),
            ])->collapsed(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        $q = fn (StockItem $r, float $v) => num($v, fmod($v, 1) ? 2 : 0, 'fr').' '.$r->unit;

        return $table->columns([
            TextColumn::make('sku')->label('Référence')->searchable()->sortable(),
            TextColumn::make('name')->label('Désignation')->searchable()->description(fn ($record) => $record->brand),
            TextColumn::make('category')->label('Catégorie')->formatStateUsing(fn ($state) => StockItem::CATEGORIES[$state] ?? $state),
            TextColumn::make('physical')->label('Physique')->state(fn (StockItem $record) => $q($record, $record->physical()))->alignEnd(),
            TextColumn::make('reserved')->label('Réservé')->state(fn (StockItem $record) => $q($record, $record->reserved()))->alignEnd(),
            TextColumn::make('available')->label('Disponible')->state(fn (StockItem $record) => $q($record, $record->available()))->alignEnd()->weight('bold')
                ->color(fn (StockItem $record) => $record->isLow() ? 'danger' : null),
            TextColumn::make('avg_cost')->label('CMP')->formatStateUsing(fn ($state) => money((float) $state, 'USD', 'fr'))->alignEnd()->toggleable(),
        ])->defaultSort('name')
            ->filters([
                SelectFilter::make('category')->label('Catégorie')->options(StockItem::CATEGORIES),
                Filter::make('low')->label('Sous le seuil')->query(fn (Builder $query) => $query->whereNotNull('low_stock_alerted_on')),
                Filter::make('active')->label('Actifs')->default()->query(fn (Builder $query) => $query->where('active', true)),
            ])
            ->recordActions([ViewAction::make()])
            ->toolbarActions([
                BulkAction::make('labels')->label('Imprimer les étiquettes QR')->icon('heroicon-o-qr-code')
                    ->action(fn (Collection $records) => self::labelsDownload($records)),
            ]);
    }

    public static function labelsDownload(iterable $records)
    {
        $items = collect($records)->map(fn (StockItem $i) => ['item' => $i, 'qr' => QrCode::dataUri($i->scanUrl(), 150)]);
        $pdf = BrandedPdf::render('pdf.stock-labels', ['items' => $items]);

        return response()->streamDownload(fn () => print ($pdf), 'ELECINFO_etiquettes_articles.pdf', ['Content-Type' => 'application/pdf']);
    }

    public static function getRelations(): array
    {
        return [
            StockItemResource\RelationManagers\MovementsRelationManager::class,
            StockItemResource\RelationManagers\ReservationsRelationManager::class,
            StockItemResource\RelationManagers\SuppliersRelationManager::class,
            StockItemResource\RelationManagers\SerialsRelationManager::class,
        ];
    }

    private static function serialsField(): Textarea
    {
        return Textarea::make('serials')->label('Numéros de série (un par ligne)')->rows(3)
            ->visible(fn (StockItem $record) => $record->serial_tracked)->required(fn (StockItem $record) => $record->serial_tracked);
    }

    private static function lines(?string $v): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $v))));
    }

    private static function source(array $data): ?Model
    {
        return match ($data['reason'] ?? null) {
            'project' => Project::query()->find($data['project_id'] ?? null),
            'ticket' => Ticket::query()->find($data['ticket_id'] ?? null),
            default => null,
        };
    }

    private static function projectSelect(): Select
    {
        return Select::make('project_id')->label('Projet')->searchable()
            ->options(fn () => Project::query()->where('status', '!=', 'closed')->orderByDesc('id')->get()->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$p->title]));
    }

    private static function ticketSelect(): Select
    {
        return Select::make('ticket_id')->label('Intervention')->searchable()
            ->options(fn () => Ticket::query()->whereNotIn('status', ['closed', 'cancelled'])->orderByDesc('id')->limit(300)->get()->mapWithKeys(fn ($t) => [$t->id => $t->reference.' — '.$t->title]));
    }

    public static function lifecycleActions(): array
    {
        $can = fn (string $p) => fn () => auth()->user()->can($p);

        return [
            Action::make('entry')->label('Entrée')->icon('heroicon-o-arrow-down-tray')->color('success')->visible($can('stock.manage'))
                ->schema([
                    Select::make('location')->label('Emplacement')->options(fn () => StockLocation::options())->default(fn () => StockLocation::default()?->id)->required(),
                    Select::make('reason')->label('Motif')->options(['initial' => 'Stock initial', 'return' => 'Retour (client, chantier)', 'purchase' => 'Achat hors bon de commande'])->required(),
                    TextInput::make('quantity')->label('Quantité')->numeric()->minValue(0.01)->required(),
                    TextInput::make('unit_cost')->label('Coût unitaire (USD)')->numeric()->minValue(0)
                        ->visible(fn (Get $get) => in_array($get('reason'), ['initial', 'purchase'], true))->required(fn (Get $get) => in_array($get('reason'), ['initial', 'purchase'], true)),
                    self::serialsField(),
                    TextInput::make('notes')->label('Précision')->maxLength(190),
                ])
                ->action(fn (StockItem $record, array $data) => InvoiceResource::run(fn () => app(StockService::class)->receive(
                    $record, StockLocation::query()->findOrFail($data['location']), (float) $data['quantity'], (float) ($data['unit_cost'] ?? $record->avg_cost),
                    $data['reason'], null, auth()->user(), self::lines($data['serials'] ?? null), $data['notes'] ?? null), 'Entrée enregistrée.')),
            Action::make('exit')->label('Sortie')->icon('heroicon-o-arrow-up-tray')->color('danger')->visible($can('stock.manage'))
                ->schema([
                    Select::make('location')->label('Emplacement')->options(fn () => StockLocation::options())->default(fn () => StockLocation::default()?->id)->required(),
                    Select::make('reason')->label('Motif')->options(collect(StockMovement::OUT_REASONS)->mapWithKeys(fn ($r) => [$r => StockMovement::REASONS[$r]]))->required()->live(),
                    self::projectSelect()->visible(fn (Get $get) => $get('reason') === 'project')->required(fn (Get $get) => $get('reason') === 'project'),
                    self::ticketSelect()->visible(fn (Get $get) => $get('reason') === 'ticket')->required(fn (Get $get) => $get('reason') === 'ticket'),
                    TextInput::make('quantity')->label('Quantité')->numeric()->minValue(0.01)->required(),
                    self::serialsField(),
                    TextInput::make('notes')->label('Précision (référence de vente, constat…)')->maxLength(190)
                        ->required(fn (Get $get) => in_array($get('reason'), ['sale', 'loss', 'return'], true)),
                ])
                ->action(fn (StockItem $record, array $data) => InvoiceResource::run(fn () => app(StockService::class)->issue(
                    $record, StockLocation::query()->findOrFail($data['location']), (float) $data['quantity'], $data['reason'], self::source($data),
                    auth()->user(), self::lines($data['serials'] ?? null), $data['notes'] ?? null), 'Sortie enregistrée.')),
            Action::make('transfer')->label('Transfert')->icon('heroicon-o-arrows-right-left')->color('gray')->visible($can('stock.manage'))
                ->schema([
                    Select::make('from')->label('De')->options(fn () => StockLocation::options())->required(),
                    Select::make('to')->label('Vers')->options(fn () => StockLocation::options())->required(),
                    TextInput::make('quantity')->label('Quantité')->numeric()->minValue(0.01)->required(),
                    self::serialsField(),
                    TextInput::make('notes')->label('Précision')->maxLength(190),
                ])
                ->action(fn (StockItem $record, array $data) => InvoiceResource::run(fn () => app(StockService::class)->transfer(
                    $record, StockLocation::query()->findOrFail($data['from']), StockLocation::query()->findOrFail($data['to']), (float) $data['quantity'],
                    auth()->user(), self::lines($data['serials'] ?? null), $data['notes'] ?? null), 'Transfert enregistré (sortie et entrée).')),
            Action::make('reserve')->label('Réserver')->icon('heroicon-o-lock-closed')->color('warning')->visible($can('stock.reserve'))
                ->schema([
                    Select::make('reason')->label('Pour')->options(['project' => 'Un projet', 'ticket' => 'Une intervention'])->required()->live(),
                    self::projectSelect()->visible(fn (Get $get) => $get('reason') === 'project')->required(fn (Get $get) => $get('reason') === 'project'),
                    self::ticketSelect()->visible(fn (Get $get) => $get('reason') === 'ticket')->required(fn (Get $get) => $get('reason') === 'ticket'),
                    TextInput::make('quantity')->label('Quantité')->numeric()->minValue(0.01)->required(),
                    TextInput::make('notes')->label('Note')->maxLength(190),
                ])
                ->modalDescription('Le matériel réservé n\'est plus disponible à la vente ni pour d\'autres dossiers.')
                ->action(fn (StockItem $record, array $data) => InvoiceResource::run(fn () => app(StockService::class)->reserve(
                    $record, (float) $data['quantity'], self::source($data) ?? throw ValidationException::withMessages(['for' => 'Choisissez le dossier.']),
                    auth()->user(), $data['notes'] ?? null), 'Matériel réservé.')),
            Action::make('label')->label('Étiquette QR')->icon('heroicon-o-qr-code')->color('gray')
                ->action(fn (StockItem $record) => self::labelsDownload([$record])),
            EditAction::make(),
        ];
    }
}
