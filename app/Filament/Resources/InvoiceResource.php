<?php

namespace App\Filament\Resources;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use App\Payments\GatewayManager;
use App\Services\DeliveryNoteService;
use App\Services\InvoicePdf;
use App\Services\InvoiceService;
use App\Services\OnlinePaymentService;
use App\Services\PaymentService;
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
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Factures, pro forma et avoirs (M08). Toutes les règles sont portées par InvoiceService. */
class InvoiceResource extends BaseResource
{
    protected static ?string $model = Invoice::class;

    protected static ?string $viewPermission = 'finance.view';

    protected static ?string $managePermission = 'finance.invoice';

    protected static string|\UnitEnum|null $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Factures';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $modelLabel = 'facture';

    protected static ?int $navigationSort = 1;

    public const STATUS_COLORS = ['draft' => 'gray', 'issued' => 'info', 'partially_paid' => 'warning', 'paid' => 'success', 'cancelled' => 'danger'];

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('client');
    }

    /** Seul un brouillon se modifie ou se supprime ; une facture émise se corrige par un avoir. */
    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record) && $record->isDraft() && ! $record->isCreditNote();
    }

    public static function canDelete(Model $record): bool
    {
        return parent::canDelete($record) && $record->isDraft();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('En-tête')->schema([
                Select::make('type')->label('Type')->options(collect(Invoice::TYPES)->except('credit_note'))->default('final')->required()->disabledOn('edit'),
                Select::make('client_id')->label('Client')->options(fn () => Client::query()->orderBy('name')->pluck('name', 'id'))->searchable()->required(),
                Select::make('project_id')->label('Projet')->options(fn () => Project::query()->orderByDesc('id')->get()->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$p->title]))->searchable()
                    ->helperText('Rattacher la facture à un projet permet de calculer sa rentabilité.'),
                TextInput::make('title')->label('Objet')->required()->maxLength(190),
                Select::make('domain')->label('Domaine')->options(fn () => collect(config('elecinfo.domains'))->mapWithKeys(fn ($d, $k) => [$k => $d['fr']])),
                Select::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF'])->default('USD')->required(),
                TextInput::make('tax_rate')->label('TVA (%)')->numeric()->minValue(0)->maxValue(100)->default(fn () => (float) settings('vat_rate', 16)),
                DatePicker::make('due_on')->label('Échéance')->native(false)->helperText('Vide = '.settings('invoice_payment_days', 30).' jours après l\'émission.'),
            ])->columns(4),
            Section::make('Lignes')->schema([
                Repeater::make('items')->relationship()->hiddenLabel()->orderColumn('position')->defaultItems(1)->minItems(1)
                    ->schema([
                        TextInput::make('description')->label('Désignation')->required()->maxLength(190)->columnSpan(3),
                        TextInput::make('quantity')->label('Qté')->numeric()->minValue(0.01)->default(1)->required(),
                        TextInput::make('unit')->label('Unité')->default('u')->maxLength(20),
                        TextInput::make('unit_price')->label('Prix unitaire HT')->numeric()->minValue(0)->required(),
                        TextInput::make('discount_pct')->label('Remise %')->numeric()->minValue(0)->maxValue(100)->default(0),
                    ])->columns(7)->itemLabel(fn (array $state) => $state['description'] ?? null)->collapsible(),
            ]),
            Textarea::make('notes')->label('Remarques imprimées sur la facture')->rows(3),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        $m = fn ($field) => fn ($state, $record) => money($state, $record->currency, 'fr');

        return $schema->components([
            Section::make()->schema([
                TextEntry::make('number')->label('Numéro')->state(fn (Invoice $record) => $record->displayNumber())->weight('bold'),
                TextEntry::make('type')->label('Type')->formatStateUsing(fn ($state) => Invoice::TYPES[$state] ?? $state),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Invoice::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                TextEntry::make('client.name')->label('Client')->url(fn ($record) => ClientResource::getUrl('view', ['record' => $record->client_id])),
                TextEntry::make('title')->label('Objet')->columnSpan(2),
                TextEntry::make('quote.number')->label('Devis')->placeholder('—')->url(fn ($record) => $record->quote_id ? QuoteResource::getUrl('view', ['record' => $record->quote_id]) : null),
                TextEntry::make('project.code')->label('Projet')->placeholder('—')->url(fn ($record) => $record->project_id ? ProjectResource::getUrl('view', ['record' => $record->project_id]) : null),
                TextEntry::make('original.number')->label('Facture corrigée')->visible(fn ($record) => $record->isCreditNote())
                    ->url(fn ($record) => $record->invoice_id ? self::getUrl('view', ['record' => $record->invoice_id]) : null),
                TextEntry::make('reason')->label('Motif de l\'avoir')->visible(fn ($record) => $record->isCreditNote())->columnSpan(3),
                TextEntry::make('issued_on')->label('Émise le')->date('d/m/Y')->placeholder('Brouillon'),
                TextEntry::make('due_on')->label('Échéance')->date('d/m/Y')->placeholder('—'),
                TextEntry::make('exchange_rate')->label('Taux figé (CDF pour 1 USD)')->placeholder('—')->formatStateUsing(fn ($state) => num((float) $state, 2)),
            ])->columns(4),
            Section::make('Lignes et montants')->schema([
                RepeatableEntry::make('items')->hiddenLabel()->schema([
                    TextEntry::make('description')->label('Désignation')->columnSpan(3),
                    TextEntry::make('quantity')->label('Qté')->formatStateUsing(fn ($state, $record) => num($state, fmod((float) $state, 1) ? 2 : 0).' '.$record->unit),
                    TextEntry::make('unit_price')->label('P.U. HT')->formatStateUsing(fn ($state, $record) => money($state, $record->invoice->currency, 'fr')),
                    TextEntry::make('discount_pct')->label('Remise')->formatStateUsing(fn ($state) => (float) $state ? num($state).' %' : '—'),
                    TextEntry::make('line_total')->label('Total HT')->formatStateUsing(fn ($state, $record) => money($state, $record->invoice->currency, 'fr')),
                ])->columns(7),
                TextEntry::make('subtotal')->label('Total HT')->formatStateUsing($m('subtotal'))->inlineLabel(),
                TextEntry::make('tax_total')->label('TVA')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr').' ('.num($record->tax_rate).' %)')->inlineLabel(),
                TextEntry::make('total')->label('Total TTC')->formatStateUsing($m('total'))->weight('bold')->inlineLabel(),
                TextEntry::make('deposits_deducted')->label('Acomptes déduits')->formatStateUsing($m('deposits_deducted'))->inlineLabel()->visible(fn ($record) => (float) $record->deposits_deducted > 0),
                TextEntry::make('paid_total')->label('Encaissé')->formatStateUsing($m('paid_total'))->inlineLabel()->visible(fn ($record) => in_array($record->type, Invoice::REVENUE_TYPES, true)),
                TextEntry::make('credited_total')->label('Avoirs')->formatStateUsing($m('credited_total'))->inlineLabel()->visible(fn ($record) => (float) $record->credited_total > 0),
                TextEntry::make('balance')->label('Reste à payer')->formatStateUsing($m('balance'))->weight('bold')->color(fn ($state) => (float) $state > 0 ? 'warning' : 'success')->inlineLabel()
                    ->visible(fn ($record) => in_array($record->type, Invoice::REVENUE_TYPES, true)),
            ]),
            Section::make('Échéancier')->schema([
                RepeatableEntry::make('schedules')->hiddenLabel()->schema([
                    TextEntry::make('label')->label('Échéance'),
                    TextEntry::make('due_on')->label('Date')->date('d/m/Y'),
                    TextEntry::make('amount')->label('Montant')->formatStateUsing(fn ($state, $record) => money($state, $record->invoice->currency, 'fr')),
                    TextEntry::make('status')->label('Statut')->badge()->state(fn ($record) => $record->statusLabel())
                        ->color(fn ($record) => $record->isLate() ? 'danger' : ['paid' => 'success', 'partial' => 'warning'][$record->status] ?? 'gray'),
                ])->columns(4),
            ])->visible(fn ($record) => $record->schedules()->exists()),
            Section::make('Encaissements rapprochés')->schema([
                RepeatableEntry::make('allocations')->hiddenLabel()->schema([
                    TextEntry::make('payment.reference')->label('Encaissement')->url(fn ($record) => PaymentResource::getUrl('view', ['record' => $record->payment_id])),
                    TextEntry::make('payment.received_on')->label('Reçu le')->date('d/m/Y'),
                    TextEntry::make('payment.method')->label('Mode')->formatStateUsing(fn ($state) => Payment::METHODS[$state] ?? $state),
                    TextEntry::make('invoice_amount')->label('Montant affecté')->formatStateUsing(fn ($state, $record) => money($state, $record->invoice->currency, 'fr')),
                ])->columns(4),
            ])->visible(fn ($record) => $record->allocations()->exists()),
            Section::make('Avoirs émis')->schema([
                RepeatableEntry::make('creditNotes')->hiddenLabel()->schema([
                    TextEntry::make('number')->label('Avoir')->url(fn ($record) => self::getUrl('view', ['record' => $record])),
                    TextEntry::make('issued_on')->label('Le')->date('d/m/Y'),
                    TextEntry::make('total')->label('Montant')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr')),
                    TextEntry::make('reason')->label('Motif'),
                ])->columns(4),
            ])->visible(fn ($record) => $record->creditNotes()->exists()),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('number')->label('Numéro')->state(fn (Invoice $record) => $record->displayNumber())->searchable(['number', 'title']),
            TextColumn::make('type')->label('Type')->formatStateUsing(fn ($state) => Invoice::TYPES[$state] ?? $state),
            TextColumn::make('client.name')->label('Client')->searchable()->description(fn ($record) => $record->title),
            TextColumn::make('issued_on')->label('Émise le')->date('d/m/Y')->sortable()->placeholder('—'),
            TextColumn::make('total')->label('Total TTC')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr'))->sortable(),
            TextColumn::make('balance')->label('Reste à payer')->formatStateUsing(fn ($state, $record) => in_array($record->type, Invoice::REVENUE_TYPES, true) ? money($state, $record->currency, 'fr') : '—'),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Invoice::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
            TextColumn::make('due_on')->label('Échéance')->date('d/m/Y')->placeholder('—')->toggleable()
                ->color(fn ($record) => $record->due_on && in_array($record->status, ['issued', 'partially_paid'], true) && $record->due_on->isPast() ? 'danger' : null),
            TextColumn::make('currency')->label('Devise')->toggleable(isToggledHiddenByDefault: true),
        ])->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('type')->label('Type')->options(Invoice::TYPES),
                SelectFilter::make('status')->label('Statut')->options(Invoice::STATUSES),
                SelectFilter::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF']),
                SelectFilter::make('domain')->label('Domaine')->options(fn () => collect(config('elecinfo.domains'))->mapWithKeys(fn ($d, $k) => [$k => $d['fr']])),
                SelectFilter::make('client_id')->label('Client')->relationship('client', 'name')->searchable(),
                Filter::make('overdue')->label('En retard de paiement')
                    ->query(fn (Builder $query) => $query->receivable()->whereDate('due_on', '<', today(config('elecinfo.timezone')))),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    /** Exécute une règle métier et affiche son message d'erreur au lieu d'une page d'erreur. */
    public static function run(callable $fn, string $ok): mixed
    {
        try {
            $result = $fn();
            Notification::make()->title($ok)->success()->send();

            return $result;
        } catch (ValidationException $e) {
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();

            return null;
        }
    }

    public static function lifecycleActions(): array
    {
        $svc = fn (): InvoiceService => app(InvoiceService::class);
        $can = fn (string $p) => auth()->user()->can($p);

        return [
            EditAction::make(),
            Action::make('issue')->label('Émettre')->icon('heroicon-o-check-badge')->color('primary')
                ->visible(fn (Invoice $record) => $record->isDraft() && $can('finance.invoice'))
                ->requiresConfirmation()->modalDescription('Le numéro définitif est attribué, le taux de change est figé et le document ne pourra plus être modifié (correction par avoir uniquement).')
                ->action(fn (Invoice $record) => self::run(function () use ($svc, $record) {
                    $svc()->assertSeparation($record, auth()->user());
                    $svc()->issue($record, auth()->user());
                }, 'Document émis.')),
            Action::make('pdf')->label('PDF')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(function (Invoice $record) {
                    $pdf = app(InvoicePdf::class);

                    return response()->streamDownload(fn () => print ($pdf->render($record)), $pdf->filename($record), ['Content-Type' => 'application/pdf']);
                }),
            Action::make('payment')->label('Enregistrer un paiement')->icon('heroicon-o-banknotes')->color('success')
                ->visible(fn (Invoice $record) => in_array($record->status, ['issued', 'partially_paid'], true) && in_array($record->type, Invoice::REVENUE_TYPES, true) && $can('finance.payments'))
                ->schema(fn (Invoice $record) => PaymentResource::paymentFields($record->currency, (float) $record->balance))
                ->action(fn (Invoice $record, array $data) => self::run(fn () => app(PaymentService::class)->record($data, auth()->user(), $record), 'Paiement enregistré, reste à payer recalculé.')),
            Action::make('payLink')->label('Lien de paiement')->icon('heroicon-o-link')->color('gray')
                ->visible(fn (Invoice $record) => in_array($record->status, ['issued', 'partially_paid'], true) && in_array($record->type, Invoice::REVENUE_TYPES, true) && $can('finance.payments'))
                ->modalHeading('Lien de paiement à transmettre au client')
                ->modalDescription(fn () => 'Valable '.config('payments.link_days').' jours. Le client y trouve la facture, le reste à payer et les instructions de règlement'
                    .(app(GatewayManager::class)->enabled() ? ', ainsi que le paiement en ligne.' : ' (le paiement en ligne est désactivé).'))
                ->schema(fn (Invoice $record) => [TextInput::make('url')->label('Lien')->default(app(OnlinePaymentService::class)->link($record))->readOnly()->copyable()])
                ->modalSubmitAction(false)->modalCancelActionLabel('Fermer')
                ->action(fn () => null),
            Action::make('schedule')->label('Échéancier')->icon('heroicon-o-calendar-days')->color('gray')
                ->visible(fn (Invoice $record) => in_array($record->type, Invoice::REVENUE_TYPES, true) && $record->status !== 'paid' && $can('finance.invoice'))
                ->fillForm(fn (Invoice $record) => ['rows' => $record->schedules()->get()->map(fn ($s) => ['label' => $s->label, 'due_on' => $s->due_on->toDateString(), 'amount' => (float) $s->amount])->all()])
                ->schema([
                    Repeater::make('rows')->label('Échéances')->schema([
                        TextInput::make('label')->label('Libellé')->maxLength(120),
                        DatePicker::make('due_on')->label('Date')->native(false)->required(),
                        TextInput::make('amount')->label('Montant')->numeric()->minValue(0.01)->required(),
                    ])->columns(3)->defaultItems(2)->minItems(1),
                ])
                ->modalDescription(fn (Invoice $record) => 'La somme des échéances doit égaler le montant à encaisser : '.money($record->isDraft() ? (float) $record->total - (float) $record->deposits_deducted : $record->amountDue(), $record->currency, 'fr').'.')
                ->action(fn (Invoice $record, array $data) => self::run(fn () => $svc()->setSchedule($record, $data['rows'], auth()->user()), 'Échéancier enregistré.')),
            Action::make('creditNote')->label('Établir un avoir')->icon('heroicon-o-receipt-refund')->color('danger')
                ->visible(fn (Invoice $record) => in_array($record->type, Invoice::REVENUE_TYPES, true) && ! $record->isDraft() && $can('finance.invoice'))
                ->schema(fn (Invoice $record) => [
                    TextInput::make('amount')->label('Montant TTC de l\'avoir ('.$record->currency.')')->numeric()->minValue(0.01)->required()
                        ->helperText('Au plus '.money($record->amountDue() - (float) $record->credited_total, $record->currency, 'fr').'.'),
                    Textarea::make('reason')->label('Motif')->required()->rows(2),
                ])
                ->modalDescription('L\'avoir est émis immédiatement avec son propre numéro (AV-) et réduit la créance du client.')
                ->action(function (Invoice $record, array $data, $livewire) use ($svc) {
                    $credit = self::run(fn () => $svc()->creditNote($record, (float) $data['amount'], $data['reason'], auth()->user()), 'Avoir émis.');
                    if ($credit) {
                        $livewire->redirect(self::getUrl('view', ['record' => $credit]));
                    }
                }),
            Action::make('toInvoice')->label('Transformer en facture')->icon('heroicon-o-document-duplicate')->color('gray')
                ->visible(fn (Invoice $record) => $record->type === 'proforma' && ! $record->isDraft() && $can('finance.invoice'))
                ->requiresConfirmation()
                ->action(function (Invoice $record, $livewire) use ($svc) {
                    $inv = self::run(fn () => $svc()->fromProforma($record, auth()->user()), 'Facture définitive préparée (brouillon).');
                    if ($inv) {
                        $livewire->redirect(self::getUrl('edit', ['record' => $inv]));
                    }
                }),
            Action::make('deliveryNote')->label('Bon de livraison')->icon('heroicon-o-truck')->color('gray')
                ->visible(fn (Invoice $record) => in_array($record->type, ['final', 'proforma'], true) && ! $record->isDraft() && $can('finance.invoice'))
                ->requiresConfirmation()
                ->action(function (Invoice $record, $livewire) {
                    $bl = self::run(fn () => app(DeliveryNoteService::class)->fromInvoice($record, auth()->user()), 'Bon de livraison préparé (brouillon).');
                    if ($bl) {
                        $livewire->redirect(DeliveryNoteResource::getUrl('edit', ['record' => $bl]));
                    }
                }),
        ];
    }
}
