<?php

namespace App\Filament\Resources;

use App\Models\ShopOrder;
use App\Services\ShopOrderService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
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
use Illuminate\Database\Eloquent\Model;

/**
 * Commandes de la boutique (M06). Le paiement est constaté par la facture (paiement en ligne ou encaissement) ;
 * l'équipe fait ensuite avancer la commande : préparation, livraison ou retrait, livrée (sortie de stock et garanties).
 */
class ShopOrderResource extends BaseResource
{
    protected static ?string $model = ShopOrder::class;

    protected static ?string $viewPermission = 'shop.view';

    protected static ?string $managePermission = 'shop.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Boutique';

    protected static ?string $navigationLabel = 'Commandes';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static ?string $modelLabel = 'commande';

    protected static ?int $navigationSort = 1;

    public const STATUS_COLORS = ['pending_approval' => 'gray', 'awaiting_payment' => 'warning', 'paid' => 'info', 'preparing' => 'info', 'shipped' => 'primary', 'ready' => 'primary', 'delivered' => 'success', 'cancelled' => 'danger'];

    public static function canCreate(): bool
    {
        return false; // les commandes naissent du tunnel de la boutique
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = ShopOrder::query()->whereIn('status', ['paid', 'preparing'])->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Commandes payées à préparer ou à expédier';
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = config('elecinfo.timezone');

        return $schema->components([
            Section::make()->schema([
                TextEntry::make('number')->label('Commande')->weight('bold'),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => ShopOrder::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                TextEntry::make('client.name')->label('Client'),
                TextEntry::make('user.name')->label('Acheteur')->placeholder('—'),
                TextEntry::make('fulfilment')->label('Remise')->formatStateUsing(fn ($state) => $state === 'delivery' ? 'Livraison' : 'Retrait à l\'agence'),
                TextEntry::make('delivery_address')->label('Adresse')->placeholder('—')->formatStateUsing(fn ($state, ShopOrder $record) => trim($state.($record->delivery_commune ? ', '.$record->delivery_commune : '').($record->zone ? ' ('.$record->zone->name.')' : ''))),
                TextEntry::make('contact_phone')->label('Téléphone'),
                TextEntry::make('payment_method')->label('Paiement')->formatStateUsing(fn ($state) => $state === 'online' ? 'En ligne' : 'Mobile money, virement ou espèces'),
                TextEntry::make('invoice.number')->label('Facture')->placeholder('—')
                    ->url(fn (ShopOrder $record) => $record->invoice && auth()->user()->can('finance.view') ? InvoiceResource::getUrl('view', ['record' => $record->invoice]) : null),
                TextEntry::make('total')->label('Total')->money('USD'),
                TextEntry::make('created_at')->label('Passée le')->dateTime('d/m/Y H:i', $tz),
                TextEntry::make('notes')->label('Remarque')->placeholder('—'),
            ])->columns(4),
            Section::make('Articles')->schema([
                RepeatableEntry::make('items')->hiddenLabel()->schema([
                    TextEntry::make('description')->label('Désignation')->columnSpan(3),
                    TextEntry::make('quantity')->label('Qté'),
                    TextEntry::make('unit_price')->label('Prix unitaire HT')->money('USD'),
                    TextEntry::make('serials')->label('N° de série')->placeholder('—')->formatStateUsing(fn ($state) => is_array($state) ? implode(', ', $state) : $state),
                ])->columns(6),
            ]),
            Section::make('Historique')->schema([
                RepeatableEntry::make('events')->hiddenLabel()->schema([
                    TextEntry::make('created_at')->label('Date')->dateTime('d/m/Y H:i', $tz),
                    TextEntry::make('status')->label('Statut')->formatStateUsing(fn ($state) => ShopOrder::STATUSES[$state] ?? $state),
                    TextEntry::make('user.name')->label('Par')->placeholder('—'),
                    TextEntry::make('note')->label('Note')->placeholder('—'),
                ])->columns(4),
            ])->collapsed(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('client'))->columns([
            TextColumn::make('number')->label('Commande')->searchable()->weight('bold'),
            TextColumn::make('client.name')->label('Client')->searchable(),
            TextColumn::make('fulfilment')->label('Remise')->formatStateUsing(fn ($state) => $state === 'delivery' ? 'Livraison' : 'Retrait'),
            TextColumn::make('total')->label('Total')->money('USD')->sortable(),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => ShopOrder::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
            TextColumn::make('created_at')->label('Date')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->sortable(),
        ])->defaultSort('created_at', 'desc')
            ->filters([SelectFilter::make('status')->label('Statut')->options(ShopOrder::STATUSES)])
            ->recordActions([ViewAction::make()]);
    }

    public static function lifecycleActions(): array
    {
        $svc = fn () => app(ShopOrderService::class);
        $can = fn (ShopOrder $o, string $to) => auth()->user()->can('shop.manage') && in_array($to, ShopOrder::TRANSITIONS[$o->status] ?? [], true);
        $step = fn (string $name, string $to, string $label, string $icon, string $ok) => Action::make($name)->label($label)->icon($icon)
            ->visible(fn (ShopOrder $record) => $can($record, $to) && match ($to) {
                'shipped' => $record->fulfilment === 'delivery', 'ready' => $record->fulfilment === 'pickup', default => true,
            })
            ->schema([TextInput::make('note')->label('Note pour le client (facultatif)')->maxLength(190)])
            ->action(fn (ShopOrder $record, array $data) => InvoiceResource::run(fn () => $svc()->transition($record, $to, auth()->user(), $data['note'] ?? null), $ok));

        return [
            Action::make('pdf')->label('Bon de commande')->icon('heroicon-o-document-arrow-down')->color('gray')
                ->action(fn (ShopOrder $record) => response()->streamDownload(fn () => print ($svc()->orderPdf($record)), $record->number.'.pdf')),
            $step('prepare', 'preparing', 'Mettre en préparation', 'heroicon-o-archive-box', 'Commande en préparation.'),
            $step('ship', 'shipped', 'Expédier', 'heroicon-o-truck', 'Commande en cours de livraison.'),
            $step('ready', 'ready', 'Prête au retrait', 'heroicon-o-building-storefront', 'Le client est prévenu que sa commande est prête.'),
            Action::make('deliver')->label('Marquer livrée')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn (ShopOrder $record) => $can($record, 'delivered'))
                ->schema(fn (ShopOrder $record) => [
                    ...$record->items()->with('stockItem')->get()->filter(fn ($i) => $i->stockItem?->serial_tracked)->map(fn ($i) => Textarea::make('serials.'.$i->id)
                        ->label('N° de série : '.$i->description)->helperText($i->quantity.' numéro(s), un par ligne.')->rows(2)->required())->values()->all(),
                    TextInput::make('note')->label('Note (facultatif)')->maxLength(190),
                ])
                ->action(fn (ShopOrder $record, array $data) => InvoiceResource::run(fn () => $svc()->transition($record, 'delivered', auth()->user(), $data['note'] ?? null,
                    collect($data['serials'] ?? [])->map(fn ($v) => preg_split('/\R+/', trim((string) $v)))->all()), 'Commande livrée : stock mis à jour et garanties créées.')),
            Action::make('cancel')->label('Annuler')->icon('heroicon-o-x-mark')->color('danger')
                ->visible(fn (ShopOrder $record) => auth()->user()->can('shop.manage') && in_array($record->status, ['pending_approval', 'awaiting_payment'], true))
                ->schema([Textarea::make('note')->label('Motif')->required()->rows(2)])
                ->action(fn (ShopOrder $record, array $data) => InvoiceResource::run(fn () => $svc()->cancel($record, auth()->user(), $data['note']), 'Commande annulée ; un avoir solde la facture.')),
        ];
    }
}
