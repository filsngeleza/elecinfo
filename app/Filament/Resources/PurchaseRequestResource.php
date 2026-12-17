<?php

namespace App\Filament\Resources;

use App\Models\Project;
use App\Models\PurchaseRequest;
use App\Models\StockItem;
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
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Demandes d'achat internes (M07) : rédaction, validation par un tiers, transformation en bon de commande. */
class PurchaseRequestResource extends BaseResource
{
    protected static ?string $model = PurchaseRequest::class;

    protected static ?string $viewPermission = 'stock.view';

    protected static ?string $managePermission = 'purchases.request';

    protected static string|\UnitEnum|null $navigationGroup = 'Achats';

    protected static ?string $navigationLabel = 'Demandes d\'achat';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $modelLabel = 'demande d\'achat';

    protected static ?string $pluralModelLabel = 'demandes d\'achat';

    protected static ?int $navigationSort = 2;

    public const STATUS_COLORS = ['draft' => 'gray', 'submitted' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'ordered' => 'info'];

    public static function getNavigationBadge(): ?string
    {
        if (! auth()->user()?->can('stock.approve')) {
            return null;
        }
        $n = PurchaseRequest::query()->where('status', 'submitted')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Demandes à valider';
    }

    public static function canEdit(Model $record): bool
    {
        return $record->status === 'draft' && parent::canEdit($record)
            && ((int) $record->requested_by === (int) auth()->id() || auth()->user()->can('purchases.manage'));
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('reason')->label('Motif')->required()->maxLength(190)->columnSpan(2),
                Select::make('project_id')->label('Projet')->searchable()
                    ->options(fn () => Project::query()->where('status', '!=', 'closed')->orderByDesc('id')->get()->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$p->title])),
                DatePicker::make('needed_by')->label('Nécessaire pour le')->native(false),
            ])->columns(2),
            Section::make('Articles demandés')->schema([
                Repeater::make('items')->relationship()->hiddenLabel()->defaultItems(1)->minItems(1)
                    ->schema([
                        Select::make('stock_item_id')->label('Article en stock')->searchable()->live()
                            ->options(fn () => StockItem::query()->where('active', true)->orderBy('name')->get()->mapWithKeys(fn ($i) => [$i->id => $i->sku.' — '.$i->name]))
                            ->afterStateUpdated(fn ($state, Set $set) => $state ? $set('description', ($i = StockItem::query()->find($state)) ? $i->sku.' — '.$i->name : null) : null)
                            ->columnSpan(2),
                        TextInput::make('description')->label('Désignation')->required()->maxLength(190)->columnSpan(2),
                        TextInput::make('quantity')->label('Quantité')->numeric()->minValue(0.01)->required(),
                    ])->columns(5),
            ]),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('reference')->label('Référence')->weight('bold'),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => PurchaseRequest::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                TextEntry::make('requester.name')->label('Demandée par')->placeholder('—'),
                TextEntry::make('needed_by')->label('Nécessaire pour le')->date('d/m/Y')->placeholder('—'),
                TextEntry::make('reason')->label('Motif')->columnSpan(2),
                TextEntry::make('project.code')->label('Projet')->placeholder('—'),
                TextEntry::make('decider.name')->label('Décision')->placeholder('—')
                    ->formatStateUsing(fn ($state, $record) => $state.' · '.$record->decided_at?->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i').($record->decision_note ? ' · '.$record->decision_note : '')),
            ])->columns(4),
            Section::make('Articles')->schema([
                RepeatableEntry::make('items')->hiddenLabel()->schema([
                    TextEntry::make('description')->label('Désignation')->columnSpan(3),
                    TextEntry::make('quantity')->label('Quantité')->formatStateUsing(fn ($state) => num((float) $state, fmod((float) $state, 1) ? 2 : 0, 'fr')),
                ])->columns(4),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['requester', 'project'])->withCount('items'))->columns([
            TextColumn::make('reference')->label('Référence')->searchable()->weight('bold'),
            TextColumn::make('reason')->label('Motif')->limit(50)->searchable(),
            TextColumn::make('project.code')->label('Projet')->placeholder('—'),
            TextColumn::make('items_count')->label('Lignes'),
            TextColumn::make('requester.name')->label('Demandée par')->placeholder('—'),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => PurchaseRequest::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
            TextColumn::make('created_at')->label('Créée le')->date('d/m/Y')->sortable(),
        ])->defaultSort('created_at', 'desc')
            ->filters([SelectFilter::make('status')->label('Statut')->options(PurchaseRequest::STATUSES)])
            ->recordActions([ViewAction::make()]);
    }

    public static function lifecycleActions(): array
    {
        $svc = fn () => app(PurchaseService::class);

        return [
            EditAction::make(),
            Action::make('submit')->label('Soumettre pour validation')->icon('heroicon-o-paper-airplane')
                ->visible(fn (PurchaseRequest $record) => $record->status === 'draft' && static::canEdit($record))
                ->requiresConfirmation()
                ->action(fn (PurchaseRequest $record) => InvoiceResource::run(fn () => $svc()->submit($record, auth()->user()), 'Demande soumise.')),
            Action::make('approve')->label('Valider')->icon('heroicon-o-check')->color('success')
                ->visible(fn (PurchaseRequest $record) => $record->status === 'submitted' && auth()->user()->can('stock.approve'))
                ->requiresConfirmation()
                ->action(fn (PurchaseRequest $record) => InvoiceResource::run(fn () => $svc()->decide($record, true, auth()->user()), 'Demande validée.')),
            Action::make('reject')->label('Refuser')->icon('heroicon-o-x-mark')->color('danger')
                ->visible(fn (PurchaseRequest $record) => $record->status === 'submitted' && auth()->user()->can('stock.approve'))
                ->schema([Textarea::make('note')->label('Motif du refus')->required()->rows(2)])
                ->action(fn (PurchaseRequest $record, array $data) => InvoiceResource::run(fn () => $svc()->decide($record, false, auth()->user(), $data['note']), 'Demande refusée.')),
            Action::make('order')->label('Créer le bon de commande')->icon('heroicon-o-shopping-cart')->color('primary')
                ->visible(fn (PurchaseRequest $record) => $record->status === 'approved' && auth()->user()->can('purchases.manage'))
                ->schema([Select::make('supplier_id')->label('Fournisseur')->options(fn () => Supplier::query()->where('active', true)->orderBy('name')->pluck('name', 'id'))->searchable()->required()])
                ->action(function (PurchaseRequest $record, array $data, $livewire) use ($svc) {
                    $po = InvoiceResource::run(fn () => $svc()->toOrder($record, Supplier::query()->findOrFail($data['supplier_id']), auth()->user()), 'Bon de commande créé en brouillon : vérifiez les prix avant de l\'émettre.');
                    if ($po) {
                        $livewire->redirect(PurchaseOrderResource::getUrl('edit', ['record' => $po]));
                    }
                }),
        ];
    }
}
