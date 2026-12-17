<?php

namespace App\Filament\Resources;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Services\PaymentService;
use App\Support\BrandedPdf;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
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
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Encaissements et file de rapprochement (M08). */
class PaymentResource extends BaseResource
{
    protected static ?string $model = Payment::class;

    protected static ?string $viewPermission = 'finance.view';

    protected static ?string $managePermission = 'finance.payments';

    protected static string|\UnitEnum|null $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Encaissements';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $modelLabel = 'encaissement';

    protected static ?int $navigationSort = 2;

    public const STATUS_COLORS = ['unmatched' => 'danger', 'partial' => 'warning', 'matched' => 'success'];

    public static function getNavigationBadge(): ?string
    {
        $n = Payment::query()->where('status', '!=', 'matched')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Encaissements à rapprocher';
    }

    /** Un encaissement ne se modifie pas : on annule ses rapprochements, puis on le supprime s'il est erroné. */
    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return parent::canDelete($record) && (float) $record->allocated == 0.0;
    }

    /** Champs communs à la saisie d'un encaissement (formulaire et action « Enregistrer un paiement »). */
    public static function paymentFields(string $currency = 'USD', ?float $amount = null): array
    {
        return [
            DatePicker::make('received_on')->label('Reçu le')->native(false)->default(today(config('elecinfo.timezone')))->required()->maxDate(today(config('elecinfo.timezone'))),
            Select::make('method')->label('Mode de paiement')->required()
                ->options(fn () => auth()->user()?->can('finance.cash') ? Payment::METHODS : collect(Payment::METHODS)->except('cash')->all())
                ->helperText(fn () => auth()->user()?->can('finance.cash') ? 'Un reçu est disponible pour chaque encaissement.' : 'La saisie d\'espèces est réservée aux rôles autorisés.'),
            Select::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF'])->default($currency)->required(),
            TextInput::make('amount')->label('Montant reçu')->numeric()->minValue(0.01)->required()->default($amount),
            TextInput::make('external_reference')->label('Référence (transaction, virement, reçu)')->maxLength(120),
            TextInput::make('payer_name')->label('Payé par')->maxLength(190),
            Textarea::make('notes')->label('Note')->rows(2)->columnSpanFull(),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Select::make('client_id')->label('Client')->options(fn () => Client::query()->orderBy('name')->pluck('name', 'id'))->searchable()
                    ->helperText('Facultatif si le payeur n\'est pas identifié : l\'encaissement attendra dans la file de rapprochement.'),
                ...self::paymentFields(),
            ])->columns(2)
                ->description('Si la référence ou la note cite un numéro de facture (FAC-…), l\'encaissement lui est rapproché automatiquement.'),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('reference')->label('Référence')->weight('bold'),
                TextEntry::make('status')->label('Rapprochement')->badge()->formatStateUsing(fn ($state) => Payment::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                TextEntry::make('client.name')->label('Client')->placeholder('Non identifié'),
                TextEntry::make('received_on')->label('Reçu le')->date('d/m/Y'),
                TextEntry::make('method')->label('Mode')->formatStateUsing(fn ($state) => Payment::METHODS[$state] ?? $state),
                TextEntry::make('amount')->label('Montant')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr'))->weight('bold'),
                TextEntry::make('allocated')->label('Rapproché')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr')),
                TextEntry::make('external_reference')->label('Référence externe')->placeholder('—'),
                TextEntry::make('payer_name')->label('Payé par')->placeholder('—'),
                TextEntry::make('exchange_rate')->label('Taux du jour (CDF pour 1 USD)')->placeholder('—')->formatStateUsing(fn ($state) => num((float) $state, 2)),
                TextEntry::make('recorder.name')->label('Enregistré par')->placeholder('—'),
                TextEntry::make('notes')->label('Note')->placeholder('—')->columnSpanFull(),
            ])->columns(4),
            Section::make('Factures rapprochées')->schema([
                RepeatableEntry::make('allocations')->hiddenLabel()->schema([
                    TextEntry::make('invoice.number')->label('Facture')->url(fn ($record) => InvoiceResource::getUrl('view', ['record' => $record->invoice_id])),
                    TextEntry::make('amount')->label('Montant affecté')->formatStateUsing(fn ($state, $record) => money($state, $record->payment->currency, 'fr')),
                    TextEntry::make('invoice_amount')->label('En devise de la facture')->formatStateUsing(fn ($state, $record) => money($state, $record->invoice->currency, 'fr')),
                    TextEntry::make('created_at')->label('Le')->dateTime('d/m/Y H:i', config('elecinfo.timezone')),
                ])->columns(4),
            ])->visible(fn ($record) => $record->allocations()->exists()),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('client'))->columns([
            TextColumn::make('reference')->label('Référence')->searchable(['reference', 'external_reference', 'payer_name']),
            TextColumn::make('received_on')->label('Reçu le')->date('d/m/Y')->sortable(),
            TextColumn::make('client.name')->label('Client')->placeholder('Non identifié')->searchable(),
            TextColumn::make('method')->label('Mode')->formatStateUsing(fn ($state) => Payment::METHODS[$state] ?? $state),
            TextColumn::make('amount')->label('Montant')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr'))->sortable(),
            TextColumn::make('status')->label('Rapprochement')->badge()->formatStateUsing(fn ($state) => Payment::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
            TextColumn::make('external_reference')->label('Réf. externe')->toggleable(),
        ])->defaultSort('received_on', 'desc')
            ->filters([
                Filter::make('queue')->label('À rapprocher')->query(fn (Builder $query) => $query->where('status', '!=', 'matched')),
                SelectFilter::make('method')->label('Mode')->options(Payment::METHODS),
                SelectFilter::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF']),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function lifecycleActions(): array
    {
        $svc = fn (): PaymentService => app(PaymentService::class);

        return [
            Action::make('allocate')->label('Rapprocher d\'une facture')->icon('heroicon-o-link')->color('primary')
                ->visible(fn (Payment $record) => $record->unallocated() > 0 && auth()->user()->can('finance.payments'))
                ->schema(fn (Payment $record) => [
                    Select::make('invoice_id')->label('Facture en attente de paiement')->required()->searchable()
                        ->options(fn () => $svc()->candidates($record)->mapWithKeys(fn (Invoice $i) => [$i->id => $i->number.' — '.$i->client->name.' — reste '.money($i->balance, $i->currency, 'fr')])),
                    TextInput::make('amount')->label('Montant à affecter ('.$record->currency.')')->numeric()->minValue(0.01)->default($record->unallocated())->required(),
                ])
                ->action(fn (Payment $record, array $data) => InvoiceResource::run(fn () => $svc()->allocate($record, Invoice::query()->findOrFail($data['invoice_id']), (float) $data['amount'], auth()->user()), 'Encaissement rapproché.')),
            Action::make('unallocate')->label('Annuler un rapprochement')->icon('heroicon-o-link-slash')->color('gray')
                ->visible(fn (Payment $record) => $record->allocations()->exists() && auth()->user()->can('finance.payments'))
                ->schema(fn (Payment $record) => [
                    Select::make('allocation_id')->label('Rapprochement')->required()
                        ->options($record->allocations()->with('invoice')->get()->mapWithKeys(fn ($a) => [$a->id => $a->invoice->number.' — '.money($a->amount, $record->currency, 'fr')])),
                ])
                ->action(fn (Payment $record, array $data) => InvoiceResource::run(fn () => $svc()->unallocate(PaymentAllocation::query()->where('payment_id', $record->id)->findOrFail($data['allocation_id']), auth()->user()), 'Rapprochement annulé.')),
            Action::make('receipt')->label('Reçu')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn (Payment $record) => (float) $record->amount > 0)
                ->action(function (Payment $record) {
                    $pdf = BrandedPdf::render('pdf.receipt', ['p' => $record->load(['client', 'allocations.invoice', 'recorder'])], $record->client?->locale);

                    return response()->streamDownload(fn () => print ($pdf), 'ELECINFO_Recu_'.$record->reference.'.pdf', ['Content-Type' => 'application/pdf']);
                }),
            DeleteAction::make(),
        ];
    }
}
