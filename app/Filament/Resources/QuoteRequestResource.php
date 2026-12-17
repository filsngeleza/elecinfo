<?php

namespace App\Filament\Resources;

use App\Filament\Support\AiPanels;
use App\Filament\Support\Fields;
use App\Filament\Support\Staff;
use App\Models\Client;
use App\Models\Opportunity;
use App\Models\Quote;
use App\Models\QuoteRequest;
use App\Services\Audit;
use App\Services\LeadService;
use App\Support\QuoteForm;
use App\Support\SolarKit;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Demandes de devis reçues (site, simulateur, espace client, saisie interne) : qualification, visite, devis. */
class QuoteRequestResource extends BaseResource
{
    protected static ?string $model = QuoteRequest::class;

    protected static ?string $viewPermission = 'quote_requests.view';

    protected static ?string $managePermission = 'quote_requests.manage';

    protected static ?string $deletePermission = 'crm.delete';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes et clients';

    protected static ?string $navigationLabel = 'Demandes de devis';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $modelLabel = 'demande de devis';

    protected static ?string $pluralModelLabel = 'demandes de devis';

    protected static ?string $recordTitleAttribute = 'reference';

    protected static ?int $navigationSort = 1;

    /** Sans vue globale : ses demandes, celles de ses clients et les nouvelles demandes non affectées. */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return parent::getEloquentQuery()->with('client')
            ->when(! $user->can('crm.view_all'), fn (Builder $q) => $q->where(fn ($w) => $w
                ->where('assigned_to', $user->id)
                ->orWhereHas('client', fn ($c) => $c->where('owner_id', $user->id))
                ->orWhere(fn ($n) => $n->whereNull('assigned_to')->where('status', 'new'))));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->where('status', 'new')->count();

        return $n ? (string) $n : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Demande')->schema([
                Select::make('client_id')->label('Client')->options(fn () => Client::query()->visibleTo(auth()->user())->orderBy('name')->pluck('name', 'id'))->searchable()->required(),
                Select::make('domain')->label('Domaine')->options(Fields::domainOptions())->required(),
                Textarea::make('description')->label('Besoin exprimé')->required()->rows(5)->columnSpanFull(),
                TextInput::make('site_address')->label('Adresse du site'),
                Select::make('commune')->label('Commune')->options(array_combine(QuoteForm::COMMUNES, QuoteForm::COMMUNES))->searchable(),
                Select::make('timeline')->label('Délai souhaité')->options(QuoteForm::timelines()),
                Select::make('budget_range')->label('Budget indicatif')->options(QuoteForm::budgets()),
                Select::make('preferred_contact')->label('Contact préféré')->options(['phone' => 'Téléphone', 'whatsapp' => 'WhatsApp', 'email' => 'E-mail'])->default('phone'),
            ])->columns(2),
            Section::make('Traitement')->schema([
                Select::make('status')->label('Statut')->options(QuoteRequest::STATUSES)->default('new')->required(),
                Select::make('assigned_to')->label('Affectée à')->options(fn () => Staff::with('quote_requests.manage')),
                DateTimePicker::make('visit_at')->label('Visite technique')->seconds(false)->timezone(config('elecinfo.timezone'))->native(false),
                Select::make('visit_technician_id')->label('Technicien pour la visite')->options(fn () => Staff::technicians()),
            ])->columns(2),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Demande')->schema([
                TextEntry::make('reference')->label('Référence')->weight('bold'),
                TextEntry::make('domain')->label('Domaine')->formatStateUsing(fn ($state) => domain_label($state)),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => QuoteRequest::STATUSES[$state] ?? $state),
                TextEntry::make('created_at')->label('Reçue le')->dateTime('d/m/Y H:i', config('elecinfo.timezone')),
                TextEntry::make('source')->label('Origine')->formatStateUsing(fn ($state) => ['web' => 'Site web', 'simulator' => 'Simulateur', 'portal' => 'Espace client', 'backoffice' => 'Saisie interne'][$state] ?? $state),
                TextEntry::make('preferred_contact')->label('Contact préféré')->formatStateUsing(fn ($state) => ['phone' => 'Téléphone', 'whatsapp' => 'WhatsApp', 'email' => 'E-mail'][$state] ?? $state),
                TextEntry::make('description')->label('Besoin exprimé')->columnSpanFull(),
                KeyValueEntry::make('answers_described')->label('Réponses au questionnaire')->keyLabel('Question')->valueLabel('Réponse')
                    ->state(fn ($record) => QuoteForm::describe($record->domain, $record->answers ?? []))->columnSpanFull()
                    ->visible(fn ($record) => ! empty(QuoteForm::describe($record->domain, $record->answers ?? []))),
                TextEntry::make('site')->label('Site')->state(fn ($record) => collect([$record->site_address, $record->commune])->filter()->implode(', '))->placeholder('—'),
                TextEntry::make('timeline')->label('Délai')->formatStateUsing(fn ($state) => QuoteForm::timelines()[$state] ?? $state)->placeholder('—'),
                TextEntry::make('budget_range')->label('Budget')->formatStateUsing(fn ($state) => QuoteForm::budgets()[$state] ?? $state)->placeholder('—'),
                TextEntry::make('preferred_visit_date')->label('Visite souhaitée')->date('d/m/Y')->placeholder('—'),
            ])->columns(4),
            Section::make('Client')->schema([
                TextEntry::make('client.name')->label('Nom')->url(fn ($record) => ClientResource::getUrl('view', ['record' => $record->client_id])),
                TextEntry::make('client.phone')->label('Téléphone')->copyable()->placeholder('—'),
                TextEntry::make('client.email')->label('E-mail')->copyable()->placeholder('—'),
                TextEntry::make('client.status')->label('Statut')->formatStateUsing(fn ($state) => Client::STATUSES[$state] ?? $state),
            ])->columns(4),
            Section::make('Traitement')->schema([
                TextEntry::make('assignee.name')->label('Affectée à')->placeholder('Non affectée'),
                TextEntry::make('visit_at')->label('Visite technique')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->placeholder('—'),
                TextEntry::make('visitTechnician.name')->label('Technicien')->placeholder('—'),
                TextEntry::make('simulation_id')->label('Simulation solaire')->placeholder('—')
                    ->url(fn ($record) => $record->simulation_id ? SolarSimulationResource::getUrl('view', ['record' => $record->simulation_id]) : null)
                    ->formatStateUsing(fn ($state) => 'Voir la simulation n° '.$state),
            ])->columns(4),
            Section::make('Aide automatique')->schema([AiPanels::suggestionsEntry()])->collapsible(),
            Section::make('Pièces jointes')->schema([
                RepeatableEntry::make('attachments')->hiddenLabel()->schema([
                    TextEntry::make('original_name')->hiddenLabel()->url(fn ($record) => route('attachments.show', $record))->openUrlInNewTab()
                        ->suffix(fn ($record) => ' ('.$record->humanSize().')'),
                ])->contained(false),
            ])->visible(fn ($record) => $record->attachments()->exists()),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('reference')->label('Référence')->searchable()->weight('bold'),
            TextColumn::make('client.name')->label('Client')->searchable()->description(fn ($record) => $record->client?->phone),
            TextColumn::make('domain')->label('Domaine')->formatStateUsing(fn ($state) => domain_label($state)),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => QuoteRequest::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['new' => 'danger', 'qualified' => 'warning', 'visit_scheduled' => 'info', 'quoted' => 'info', 'won' => 'success'][$state] ?? 'gray'),
            TextColumn::make('assignee.name')->label('Affectée à')->placeholder('—'),
            TextColumn::make('created_at')->label('Reçue le')->dateTime('d/m/Y H:i', config('elecinfo.timezone'))->sortable(),
        ])->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Statut')->options(QuoteRequest::STATUSES),
                SelectFilter::make('domain')->label('Domaine')->options(Fields::domainOptions()),
                SelectFilter::make('assigned_to')->label('Affectée à')->relationship('assignee', 'name'),
            ])
            ->recordActions([ViewAction::make()]);
    }

    /** Actions de traitement affichées sur la fiche. */
    public static function processingActions(): array
    {
        $can = fn () => auth()->user()->can('quote_requests.manage');

        return [
            Action::make('take')->label('Prendre en charge')->icon('heroicon-o-hand-raised')
                ->visible(fn (QuoteRequest $record) => $can() && ! $record->assigned_to)
                ->action(function (QuoteRequest $record) {
                    $record->update(['assigned_to' => auth()->id(), 'status' => $record->status === 'new' ? 'qualified' : $record->status]);
                    if (! $record->client->owner_id) {
                        $record->client->update(['owner_id' => auth()->id()]);
                    }
                    Audit::log('quote_request.taken', $record);
                }),
            Action::make('scheduleVisit')->label('Planifier la visite')->icon('heroicon-o-calendar-days')->color('gray')
                ->visible(fn (QuoteRequest $record) => $can() && in_array($record->status, ['new', 'qualified', 'visit_scheduled'], true))
                ->fillForm(fn (QuoteRequest $record) => ['visit_at' => $record->visit_at, 'visit_technician_id' => $record->visit_technician_id])
                ->schema([
                    DateTimePicker::make('visit_at')->label('Date et heure')->required()->seconds(false)->timezone(config('elecinfo.timezone'))->native(false)->minDate(now()->startOfDay()),
                    Select::make('visit_technician_id')->label('Technicien')->options(fn () => Staff::technicians())->required(),
                ])
                ->action(function (QuoteRequest $record, array $data) {
                    $record->update([...$data, 'status' => 'visit_scheduled']);
                    app(LeadService::class)->logInteraction($record->client, 'Visite technique planifiée ('.$record->reference.')', 'Le '.$record->visit_at->timezone(config('elecinfo.timezone'))->format('d/m/Y à H:i'), $record, 'note', auth()->id());
                    Audit::log('quote_request.visit_scheduled', $record, $data);
                    Notification::make()->title('Visite planifiée. Pensez à confirmer le rendez-vous au client.')->success()->send();
                }),
            Action::make('createQuote')->label('Rédiger le devis')->icon('heroicon-o-document-plus')->color('primary')
                ->visible(fn (QuoteRequest $record) => auth()->user()->can('quotes.manage') && in_array($record->status, ['new', 'qualified', 'visit_scheduled'], true))
                ->action(function (QuoteRequest $record, $livewire) {
                    $opp = Opportunity::query()->firstOrCreate(['quote_request_id' => $record->id], [
                        'client_id' => $record->client_id,
                        'title' => domain_label($record->domain).' — '.$record->client->name,
                        'domain' => $record->domain,
                        'stage' => 'qualified',
                        'probability' => Opportunity::STAGE_PROBABILITY['qualified'],
                        'owner_id' => $record->assigned_to ?? auth()->id(),
                    ]);
                    // Demande solaire issue du simulateur : désignation ELECINFO « Installation du générateur photovoltaïque 5KVA_10KWh_2,7KWc ».
                    $solar = $record->domain === 'solaire' && $record->simulation;
                    $quote = Quote::query()->create([
                        'group_uuid' => (string) Str::uuid(),
                        'client_id' => $record->client_id,
                        'quote_request_id' => $record->id,
                        'opportunity_id' => $opp->id,
                        'title' => $solar ? SolarKit::fromResults($record->simulation->results) : domain_label($record->domain).' — '.Str::limit($record->description, 80, '…'),
                        'currency' => 'USD',
                        'tax_rate' => (float) settings('vat_rate', 16),
                        'terms' => settings('quote_terms'),
                        'created_by' => auth()->id(),
                    ]);
                    if ($record->domain === 'solaire') {
                        // Ligne forfaitaire à chiffrer : le devis ne peut pas être soumis tant que son prix est nul.
                        $quote->items()->create(['description' => SolarKit::INSTALLATION_FEE, 'quantity' => 1, 'unit' => 'forfait', 'unit_price' => 0, 'position' => 99]);
                    }
                    $livewire->redirect(QuoteResource::getUrl('edit', ['record' => $quote]));
                }),
            Action::make('lost')->label('Classer sans suite')->icon('heroicon-o-x-circle')->color('danger')
                ->visible(fn (QuoteRequest $record) => $can() && ! in_array($record->status, ['won', 'lost', 'cancelled'], true))
                ->schema([
                    Select::make('status')->label('Motif')->options(['lost' => 'Perdue (concurrent, prix, report…)', 'cancelled' => 'Annulée / doublon / hors périmètre'])->required(),
                    Textarea::make('reason')->label('Précisions')->required()->rows(2),
                ])
                ->action(function (QuoteRequest $record, array $data) {
                    $record->update(['status' => $data['status']]);
                    app(LeadService::class)->logInteraction($record->client, 'Demande '.$record->reference.' classée sans suite', $data['reason'], $record, 'note', auth()->id());
                    Audit::log('quote_request.closed', $record, $data);
                }),
            EditAction::make()->visible($can),
        ];
    }
}
