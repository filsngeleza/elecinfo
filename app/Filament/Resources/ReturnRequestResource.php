<?php

namespace App\Filament\Resources;

use App\Models\ReturnRequest;
use App\Services\ShopOrderService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Retours produits : un retour accepté remet le matériel en stock et crée un avoir lié à la facture d'origine (M06). */
class ReturnRequestResource extends BaseResource
{
    protected static ?string $model = ReturnRequest::class;

    protected static ?string $viewPermission = 'shop.view';

    protected static ?string $managePermission = 'shop.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Boutique';

    protected static ?string $navigationLabel = 'Retours';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-left';

    protected static ?string $modelLabel = 'retour';

    protected static ?int $navigationSort = 2;

    public const STATUS_COLORS = ['requested' => 'warning', 'accepted' => 'success', 'rejected' => 'danger'];

    public static function canCreate(): bool
    {
        return false;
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
        $n = ReturnRequest::query()->where('status', 'requested')->count();

        return $n ? (string) $n : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('number')->label('Retour')->weight('bold'),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => ReturnRequest::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                TextEntry::make('order.number')->label('Commande')->url(fn (ReturnRequest $record) => ShopOrderResource::getUrl('view', ['record' => $record->shop_order_id])),
                TextEntry::make('client.name')->label('Client'),
                TextEntry::make('reason')->label('Motif')->columnSpan(2),
                TextEntry::make('creditNote.number')->label('Avoir')->placeholder('—'),
                TextEntry::make('amount')->label('Montant remboursé')->money('USD'),
                TextEntry::make('decision_note')->label('Note de décision')->placeholder('—')->columnSpanFull(),
            ])->columns(4),
            Section::make('Articles retournés')->schema([
                RepeatableEntry::make('items')->hiddenLabel()->schema([
                    TextEntry::make('orderItem.description')->label('Désignation')->columnSpan(3),
                    TextEntry::make('quantity')->label('Quantité'),
                ])->columns(4),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['order', 'client']))->columns([
            TextColumn::make('number')->label('Retour')->searchable()->weight('bold'),
            TextColumn::make('order.number')->label('Commande'),
            TextColumn::make('client.name')->label('Client'),
            TextColumn::make('reason')->label('Motif')->limit(50),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => ReturnRequest::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
            TextColumn::make('created_at')->label('Demandé le')->date('d/m/Y')->sortable(),
        ])->defaultSort('created_at', 'desc')
            ->filters([SelectFilter::make('status')->label('Statut')->options(ReturnRequest::STATUSES)])
            ->recordActions([ViewAction::make()]);
    }

    public static function lifecycleActions(): array
    {
        $svc = fn () => app(ShopOrderService::class);

        return [
            Action::make('accept')->label('Accepter le retour')->icon('heroicon-o-check')->color('success')
                ->visible(fn (ReturnRequest $record) => $record->status === 'requested' && auth()->user()->can('shop.manage'))
                ->modalDescription('Le matériel est remis en stock et un avoir est émis sur la facture d\'origine, au prix payé.')
                ->schema([Textarea::make('note')->label('Note (facultatif)')->rows(2)])
                ->action(fn (ReturnRequest $record, array $data) => InvoiceResource::run(fn () => $svc()->decideReturn($record, true, auth()->user(), $data['note'] ?? null), 'Retour accepté : avoir émis.')),
            Action::make('reject')->label('Refuser')->icon('heroicon-o-x-mark')->color('danger')
                ->visible(fn (ReturnRequest $record) => $record->status === 'requested' && auth()->user()->can('shop.manage'))
                ->schema([Textarea::make('note')->label('Motif du refus (communiqué au client)')->required()->rows(2)])
                ->action(fn (ReturnRequest $record, array $data) => InvoiceResource::run(fn () => $svc()->decideReturn($record, false, auth()->user(), $data['note']), 'Retour refusé.')),
        ];
    }
}
