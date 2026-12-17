<?php

namespace App\Filament\Resources;

use App\Models\Client;
use App\Models\PriceItem;
use App\Models\Project;
use App\Models\Quote;
use App\Services\Audit;
use App\Services\DeliveryNoteService;
use App\Services\InvoiceService;
use App\Services\ProjectService;
use App\Services\QuotePdf;
use App\Services\QuoteService;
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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Devis (M03) : lignes issues de la grille de prix, calcul automatique, validation au-delà d'un seuil,
 * envoi d'un lien sécurisé, versions, transformation en intervention.
 */
class QuoteResource extends BaseResource
{
    protected static ?string $model = Quote::class;

    protected static ?string $viewPermission = 'quotes.view';

    protected static ?string $managePermission = 'quotes.manage';

    protected static ?string $deletePermission = 'crm.delete';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes et clients';

    protected static ?string $navigationLabel = 'Devis';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?string $modelLabel = 'devis';

    protected static ?string $pluralModelLabel = 'devis';

    protected static ?int $navigationSort = 5;

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return parent::getEloquentQuery()->with('client')
            ->when(! $user->can('crm.view_all'), fn (Builder $q) => $q->where(fn ($w) => $w->where('created_by', $user->id)->orWhereHas('client', fn ($c) => $c->where('owner_id', $user->id))));
    }

    public static function getNavigationBadge(): ?string
    {
        if (! auth()->user()->can('quotes.approve')) {
            return null;
        }
        $n = static::getEloquentQuery()->where('status', 'pending_approval')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Devis à valider';
    }

    /** Un devis n'est modifiable qu'en brouillon : ensuite, nouvelle version. */
    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record) && $record->status === 'draft';
    }

    public static function canDelete(Model $record): bool
    {
        return parent::canDelete($record) && $record->status === 'draft' && ! $record->number;
    }

    public static function form(Schema $schema): Schema
    {
        $recalc = function (Get $get, Set $set) {
            $q = (float) $get('quantity');
            $p = (float) $get('unit_price');
            $d = (float) $get('discount_pct');
            $set('line_total', number_format($q * $p * (1 - $d / 100), 2, '.', ''));
        };

        return $schema->components([
            Section::make('En-tête')->schema([
                Select::make('client_id')->label('Client')->options(fn () => Client::query()->visibleTo(auth()->user())->orderBy('name')->pluck('name', 'id'))->searchable()->required(),
                TextInput::make('title')->label('Objet')->required()->maxLength(190),
                Select::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF'])->default('USD')->required(),
                TextInput::make('tax_rate')->label('TVA (%)')->numeric()->minValue(0)->maxValue(100)->default(fn () => (float) settings('vat_rate', 16))
                    ->helperText('Mettre 0 si le client est exonéré.'),
                DatePicker::make('valid_until')->label('Valable jusqu\'au')->native(false)->helperText('Vide = '.settings('quote_validity_days', 30).' jours à compter de l\'envoi.'),
            ])->columns(3),
            Section::make('Lignes')->schema([
                Repeater::make('items')->relationship()->hiddenLabel()->orderColumn('position')->defaultItems(1)->minItems(1)
                    ->schema([
                        Select::make('price_item_id')->label('Article de la grille')->columnSpan(3)
                            ->options(fn () => PriceItem::query()->where('is_active', true)->orderBy('domain')->orderBy('name')->get()->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$p->name.' ('.money($p->unit_price, $p->currency, 'fr').' / '.$p->unit.')']))
                            ->searchable()->live()
                            ->afterStateUpdated(function ($state, Set $set, Get $get) use ($recalc) {
                                if ($p = PriceItem::find($state)) {
                                    $set('description', $p->name);
                                    $set('unit', $p->unit);
                                    $set('unit_price', $p->unit_price);
                                    $recalc($get, $set);
                                }
                            }),
                        TextInput::make('description')->label('Désignation')->required()->maxLength(190)->columnSpan(3),
                        TextInput::make('quantity')->label('Qté')->numeric()->minValue(0.01)->default(1)->required()->live(onBlur: true)->afterStateUpdated($recalc),
                        TextInput::make('unit')->label('Unité')->default('u')->maxLength(20),
                        TextInput::make('unit_price')->label('Prix unitaire HT')->numeric()->minValue(0)->required()->live(onBlur: true)->afterStateUpdated($recalc),
                        TextInput::make('discount_pct')->label('Remise %')->numeric()->minValue(0)->maxValue(100)->default(0)->live(onBlur: true)->afterStateUpdated($recalc),
                        TextInput::make('line_total')->label('Total HT')->disabled()->dehydrated(false)->columnSpan(2),
                    ])->columns(6)->itemLabel(fn (array $state) => $state['description'] ?? null)->collapsible()->cloneable(),
            ]),
            Section::make('Conditions')->schema([
                Textarea::make('notes')->label('Remarques pour le client')->rows(3),
                Textarea::make('terms')->label('Conditions (paiement, délais, garantie)')->rows(3)->default(fn () => settings('quote_terms')),
            ])->columns(2)->collapsed(),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = config('elecinfo.timezone');

        return $schema->components([
            Section::make()->schema([
                TextEntry::make('number')->label('Numéro')->state(fn ($record) => $record->displayNumber())->weight('bold'),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Quote::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['pending_approval' => 'warning', 'approved' => 'info', 'sent' => 'info', 'accepted' => 'success', 'converted' => 'success', 'refused' => 'danger'][$state] ?? 'gray'),
                TextEntry::make('client.name')->label('Client')->url(fn ($record) => ClientResource::getUrl('view', ['record' => $record->client_id])),
                TextEntry::make('title')->label('Objet'),
                TextEntry::make('quoteRequest.reference')->label('Demande')->placeholder('—')
                    ->url(fn ($record) => $record->quote_request_id ? QuoteRequestResource::getUrl('view', ['record' => $record->quote_request_id]) : null),
                TextEntry::make('creator.name')->label('Rédigé par')->placeholder('—'),
                TextEntry::make('approver.name')->label('Validé par')->placeholder('—'),
                TextEntry::make('valid_until')->label('Valable jusqu\'au')->date('d/m/Y')->placeholder('À l\'envoi'),
                TextEntry::make('sent_at')->label('Envoyé le')->dateTime('d/m/Y H:i', $tz)->placeholder('—'),
                TextEntry::make('responded_at')->label('Réponse le')->dateTime('d/m/Y H:i', $tz)->placeholder('—')
                    ->suffix(fn ($record) => $record->response_name ? ' par '.$record->response_name : ''),
                TextEntry::make('refusal_reason')->label('Motif du refus')->visible(fn ($record) => filled($record->refusal_reason))->columnSpanFull(),
            ])->columns(4),
            Section::make('Lignes')->schema([
                RepeatableEntry::make('items')->hiddenLabel()->schema([
                    TextEntry::make('description')->label('Désignation')->columnSpan(3),
                    TextEntry::make('quantity')->label('Qté')->formatStateUsing(fn ($state, $record) => num($state, fmod((float) $state, 1) ? 2 : 0).' '.$record->unit),
                    TextEntry::make('unit_price')->label('P.U. HT')->formatStateUsing(fn ($state, $record) => money($state, $record->quote->currency, 'fr')),
                    TextEntry::make('discount_pct')->label('Remise')->formatStateUsing(fn ($state) => (float) $state ? num($state).' %' : '—'),
                    TextEntry::make('line_total')->label('Total HT')->formatStateUsing(fn ($state, $record) => money($state, $record->quote->currency, 'fr')),
                ])->columns(7),
                TextEntry::make('subtotal')->label('Total HT')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr'))->inlineLabel(),
                TextEntry::make('discount_total')->label('dont remises')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr'))->inlineLabel(),
                TextEntry::make('tax_total')->label('TVA')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr').' ('.num($record->tax_rate).' %)')->inlineLabel(),
                TextEntry::make('total')->label('Total TTC')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr'))->weight('bold')->inlineLabel(),
            ]),
            Section::make('Versions')->schema([
                RepeatableEntry::make('versions')->hiddenLabel()->schema([
                    TextEntry::make('version')->label('Version')->url(fn ($record) => QuoteResource::getUrl('view', ['record' => $record])),
                    TextEntry::make('status')->label('Statut')->formatStateUsing(fn ($state) => Quote::STATUSES[$state] ?? $state),
                    TextEntry::make('total')->label('Total')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr')),
                    TextEntry::make('created_at')->label('Créée le')->date('d/m/Y'),
                ])->columns(4),
            ])->visible(fn ($record) => $record->versions()->count() > 1)->collapsed(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('number')->label('Numéro')->state(fn ($record) => $record->displayNumber())->searchable(['number', 'title']),
            TextColumn::make('client.name')->label('Client')->searchable()->description(fn ($record) => $record->title),
            TextColumn::make('total')->label('Total TTC')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr'))->sortable(),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Quote::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['pending_approval' => 'warning', 'approved' => 'info', 'sent' => 'info', 'accepted' => 'success', 'converted' => 'success', 'refused' => 'danger'][$state] ?? 'gray'),
            TextColumn::make('valid_until')->label('Validité')->date('d/m/Y')->placeholder('—')->toggleable(),
            TextColumn::make('creator.name')->label('Rédigé par')->toggleable(),
            TextColumn::make('updated_at')->label('Modifié le')->dateTime('d/m/Y', config('elecinfo.timezone'))->sortable(),
        ])->defaultSort('updated_at', 'desc')
            ->filters([SelectFilter::make('status')->label('Statut')->options(Quote::STATUSES)])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    /** Actions du cycle de vie, chacune déléguée à QuoteService qui porte les règles. */
    public static function lifecycleActions(): array
    {
        $svc = fn (): QuoteService => app(QuoteService::class);
        $run = function (callable $fn, string $ok) {
            try {
                $fn();
                Notification::make()->title($ok)->success()->send();
            } catch (ValidationException $e) {
                Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
            }
        };

        return [
            EditAction::make(),
            Action::make('submit')->label('Soumettre')->icon('heroicon-o-paper-airplane')->color('primary')
                ->visible(fn (Quote $record) => $record->status === 'draft' && auth()->user()->can('quotes.manage'))
                ->requiresConfirmation()->modalDescription('Au-delà du seuil de montant ou de remise, le devis part en validation auprès d\'un responsable. Sinon il est validé directement.')
                ->action(fn (Quote $record) => $run(fn () => $svc()->submitForApproval($record, auth()->user()), 'Devis soumis.')),
            Action::make('approve')->label('Valider')->icon('heroicon-o-check-badge')->color('success')
                ->visible(fn (Quote $record) => $record->status === 'pending_approval' && auth()->user()->can('quotes.approve'))
                ->requiresConfirmation()
                ->action(fn (Quote $record) => $run(fn () => $svc()->approve($record, auth()->user()), 'Devis validé.')),
            Action::make('reject')->label('Renvoyer en brouillon')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn (Quote $record) => $record->status === 'pending_approval' && auth()->user()->can('quotes.approve'))
                ->schema([Textarea::make('reason')->label('Corrections demandées')->required()])
                ->action(function (Quote $record, array $data) {
                    $record->update(['status' => 'draft']);
                    Audit::log('quote.returned', $record, $data);
                }),
            Action::make('send')->label('Envoyer au client')->icon('heroicon-o-envelope')->color('primary')
                ->visible(fn (Quote $record) => $record->status === 'approved' && auth()->user()->can('quotes.manage'))
                ->requiresConfirmation()->modalDescription(fn (Quote $record) => $record->client->email
                    ? 'Le devis sera numéroté et envoyé à '.$record->client->email.' avec un lien sécurisé pour l\'accepter ou le refuser.'
                    : 'Ce client n\'a pas d\'adresse e-mail : le lien sécurisé s\'affichera pour être transmis par WhatsApp ou SMS.')
                ->action(function (Quote $record) use ($svc) {
                    try {
                        $url = $svc()->send($record, auth()->user());
                        Notification::make()->title('Devis '.$record->displayNumber().' envoyé.')
                            ->body('Lien client (affiché une seule fois, valable jusqu\'à la réponse) : '.$url)->success()->persistent()->send();
                    } catch (ValidationException $e) {
                        Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
                    }
                }),
            Action::make('newVersion')->label('Nouvelle version')->icon('heroicon-o-document-duplicate')->color('gray')
                ->visible(fn (Quote $record) => in_array($record->status, ['sent', 'refused', 'expired'], true) && auth()->user()->can('quotes.manage'))
                ->requiresConfirmation()->modalDescription('L\'ancienne version reste consultable ; si elle était en attente de réponse, son lien client est désactivé.')
                ->action(function (Quote $record, $livewire) use ($svc) {
                    $copy = $svc()->newVersion($record, auth()->user());
                    $livewire->redirect(QuoteResource::getUrl('edit', ['record' => $copy]));
                }),
            Action::make('convert')->label('Créer l\'intervention')->icon('heroicon-o-wrench-screwdriver')->color('success')
                ->visible(fn (Quote $record) => $record->status === 'accepted' && auth()->user()->can('tickets.manage'))
                ->requiresConfirmation()
                ->action(function (Quote $record, $livewire) use ($svc) {
                    $ticket = $svc()->convertToTicket($record, auth()->user());
                    $livewire->redirect(TicketResource::getUrl('view', ['record' => $ticket]));
                }),
            Action::make('project')->label('Créer le projet')->icon('heroicon-o-rectangle-group')->color('success')
                ->visible(fn (Quote $record) => in_array($record->status, ['accepted', 'converted'], true) && auth()->user()->can('projects.manage') && ! Project::query()->where('quote_id', $record->id)->exists())
                ->schema([Select::make('type')->label('Type de projet')->options(Project::TYPES)->required()])
                ->action(function (Quote $record, array $data, $livewire) {
                    try {
                        $project = app(ProjectService::class)->createFromQuote($record, $data['type'], auth()->user());
                        $livewire->redirect(ProjectResource::getUrl('view', ['record' => $project]));
                    } catch (ValidationException $e) {
                        Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
                    }
                }),
            Action::make('invoice')->label('Facturer')->icon('heroicon-o-document-text')->color('success')
                ->visible(fn (Quote $record) => in_array($record->status, ['approved', 'sent', 'accepted', 'converted'], true) && auth()->user()->can('finance.invoice'))
                ->schema(fn (Quote $record) => [
                    Select::make('type')->label('Document')->required()->live()
                        ->options(in_array($record->status, ['accepted', 'converted'], true)
                            ? ['deposit' => 'Facture d\'acompte', 'final' => 'Facture définitive', 'proforma' => 'Pro forma']
                            : ['proforma' => 'Pro forma']),
                    TextInput::make('deposit_pct')->label('Acompte (%)')->numeric()->minValue(1)->maxValue(100)->default(fn () => (float) settings('quote_deposit_pct', 60))
                        ->visible(fn (Get $get) => $get('type') === 'deposit'),
                ])
                ->modalDescription('Les lignes du devis sont reprises sans ressaisie. La facture est créée en brouillon.')
                ->action(function (Quote $record, array $data, $livewire) {
                    $inv = InvoiceResource::run(fn () => app(InvoiceService::class)->fromQuote($record, $data['type'], auth()->user(), isset($data['deposit_pct']) ? (float) $data['deposit_pct'] : null), 'Facture préparée (brouillon).');
                    if ($inv) {
                        $livewire->redirect(InvoiceResource::getUrl('view', ['record' => $inv]));
                    }
                }),
            Action::make('deliveryNote')->label('Bon de livraison')->icon('heroicon-o-truck')->color('gray')
                ->visible(fn (Quote $record) => in_array($record->status, ['accepted', 'converted'], true) && auth()->user()->can('finance.invoice'))
                ->requiresConfirmation()->modalDescription('Les articles du devis sont repris ; le bon est lié à la facture définitive si elle existe.')
                ->action(function (Quote $record, $livewire) {
                    $bl = InvoiceResource::run(fn () => app(DeliveryNoteService::class)->fromQuote($record, auth()->user()), 'Bon de livraison préparé (brouillon).');
                    if ($bl) {
                        $livewire->redirect(DeliveryNoteResource::getUrl('edit', ['record' => $bl]));
                    }
                }),
            Action::make('pdf')->label('PDF')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(function (Quote $record) {
                    $pdf = app(QuotePdf::class);

                    return response()->streamDownload(fn () => print ($pdf->render($record)), $pdf->filename($record), ['Content-Type' => 'application/pdf']);
                }),
        ];
    }
}
