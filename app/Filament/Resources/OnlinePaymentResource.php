<?php

namespace App\Filament\Resources;

use App\Models\OnlinePayment;
use App\Services\OnlinePaymentService;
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

/** Transactions de paiement en ligne (M09) : suivi, échecs, remboursements. */
class OnlinePaymentResource extends BaseResource
{
    protected static ?string $model = OnlinePayment::class;

    protected static ?string $viewPermission = 'finance.view';

    protected static ?string $managePermission = 'finance.refunds';

    protected static string|\UnitEnum|null $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Paiements en ligne';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static ?string $modelLabel = 'paiement en ligne';

    protected static ?string $pluralModelLabel = 'paiements en ligne';

    protected static ?int $navigationSort = 7;

    public const STATUS_COLORS = ['pending' => 'warning', 'succeeded' => 'success', 'failed' => 'danger', 'partially_refunded' => 'info', 'refunded' => 'gray'];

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

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('provider_reference')->label('Référence prestataire')->weight('bold'),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => OnlinePayment::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                TextEntry::make('invoice.number')->label('Facture')->url(fn ($record) => InvoiceResource::getUrl('view', ['record' => $record->invoice_id])),
                TextEntry::make('client.name')->label('Client'),
                TextEntry::make('amount')->label('Montant')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr')),
                TextEntry::make('method')->label('Moyen')->formatStateUsing(fn ($state) => OnlinePayment::METHODS[$state] ?? $state),
                TextEntry::make('operator')->label('Opérateur')->placeholder('—')->formatStateUsing(fn ($state) => config('payments.mobile_operators')[$state] ?? $state),
                TextEntry::make('phone')->label('Téléphone')->state(fn (OnlinePayment $record) => $record->maskedPhone())->placeholder('—'),
                TextEntry::make('gateway')->label('Prestataire'),
                TextEntry::make('payment.reference')->label('Encaissement')->placeholder('—')->url(fn ($record) => $record->payment_id ? PaymentResource::getUrl('view', ['record' => $record->payment_id]) : null),
                TextEntry::make('refunded_amount')->label('Remboursé')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr')),
                TextEntry::make('failure_reason')->label('Motif de l\'échec')->placeholder('—'),
            ])->columns(4),
            Section::make('Remboursements')->schema([
                RepeatableEntry::make('refunds')->hiddenLabel()->schema([
                    TextEntry::make('created_at')->label('Le')->dateTime('d/m/Y H:i', config('elecinfo.timezone')),
                    TextEntry::make('amount')->label('Montant')->formatStateUsing(fn ($state, $record) => money($state, $record->onlinePayment->currency, 'fr')),
                    TextEntry::make('status')->label('Résultat')->formatStateUsing(fn ($state) => $state === 'succeeded' ? 'Effectué' : 'Refusé'),
                    TextEntry::make('creditNote.number')->label('Avoir')->placeholder('—'),
                    TextEntry::make('reason')->label('Motif'),
                ])->columns(5),
            ])->visible(fn ($record) => $record->refunds()->exists()),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['invoice', 'client']))->columns([
            TextColumn::make('created_at')->label('Le')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->sortable(),
            TextColumn::make('invoice.number')->label('Facture')->searchable(),
            TextColumn::make('client.name')->label('Client')->searchable(),
            TextColumn::make('method')->label('Moyen')->formatStateUsing(fn ($state, $record) => (OnlinePayment::METHODS[$state] ?? $state).($record->operator ? ' · '.(config('payments.mobile_operators')[$record->operator] ?? $record->operator) : '')),
            TextColumn::make('amount')->label('Montant')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr')),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => OnlinePayment::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
            TextColumn::make('provider_reference')->label('Réf. prestataire')->toggleable(),
        ])->defaultSort('created_at', 'desc')
            ->filters([SelectFilter::make('status')->label('Statut')->options(OnlinePayment::STATUSES), SelectFilter::make('method')->label('Moyen')->options(OnlinePayment::METHODS)])
            ->recordActions([ViewAction::make()]);
    }

    public static function refundAction(): Action
    {
        return Action::make('refund')->label('Rembourser')->icon('heroicon-o-arrow-uturn-left')->color('danger')
            ->visible(fn (OnlinePayment $record) => $record->refundable() > 0 && auth()->user()->can('finance.refunds'))
            ->schema(fn (OnlinePayment $record) => [
                TextInput::make('amount')->label('Montant à rembourser ('.$record->currency.')')->numeric()->minValue(0.01)->default($record->refundable())->required()
                    ->helperText('Au plus '.money($record->refundable(), $record->currency, 'fr').'.'),
                Textarea::make('reason')->label('Motif')->required()->rows(2),
            ])
            ->modalDescription('Le remboursement est demandé au prestataire. S\'il est accepté, un avoir est émis sur la facture et l\'opération est journalisée.')
            ->action(fn (OnlinePayment $record, array $data) => InvoiceResource::run(fn () => app(OnlinePaymentService::class)->refund($record, (float) $data['amount'], $data['reason'], auth()->user()), 'Remboursement effectué, avoir émis.'));
    }
}
