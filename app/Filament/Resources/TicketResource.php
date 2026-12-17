<?php

namespace App\Filament\Resources;

use App\Filament\Support\AiPanels;
use App\Filament\Support\Fields;
use App\Filament\Support\Staff;
use App\Models\Client;
use App\Models\ClientSite;
use App\Models\EmployeeCertification;
use App\Models\Equipment;
use App\Models\Project;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\Audit;
use App\Services\HrService;
use App\Services\InterventionReportPdf;
use App\Services\TicketService;
use App\Support\QuoteForm;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Interventions techniques (M04) : planification, affectation, suivi des statuts, rapport. */
class TicketResource extends BaseResource
{
    protected static ?string $model = Ticket::class;

    protected static ?string $viewPermission = 'tickets.view';

    protected static ?string $managePermission = 'tickets.manage';

    protected static ?string $deletePermission = 'crm.delete';

    protected static string|\UnitEnum|null $navigationGroup = 'Interventions';

    protected static ?string $navigationLabel = 'Interventions';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static ?string $modelLabel = 'intervention';

    protected static ?string $recordTitleAttribute = 'reference';

    protected static ?int $navigationSort = 1;

    /** Un technicien ne voit que les interventions qui lui sont affectées. */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return parent::getEloquentQuery()->with(['client', 'technicians'])
            ->when(! $user->can('tickets.view_all'), fn (Builder $q) => $q->whereHas('technicians', fn ($t) => $t->whereKey($user->id)));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->whereNotIn('status', ['resolved', 'closed', 'cancelled'])->where('due_at', '<', now())->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Interventions en retard sur le délai cible';
    }

    public static function canDelete(Model $record): bool
    {
        return parent::canDelete($record) && $record->status === 'new';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Demande')->schema([
                Select::make('client_id')->label('Client')->options(fn () => Client::query()->orderBy('name')->pluck('name', 'id'))->searchable()->required()->live(),
                Select::make('client_site_id')->label('Site du client')->options(fn (Get $get) => ClientSite::query()->where('client_id', $get('client_id'))->pluck('name', 'id'))
                    ->visible(fn (Get $get) => filled($get('client_id'))),
                Select::make('equipment_id')->label('Équipement (GMAO)')->placeholder('—')->searchable()
                    ->options(fn (Get $get) => Equipment::query()->where('client_id', $get('client_id'))->where('status', '!=', 'decommissioned')->get()->mapWithKeys(fn ($e) => [$e->id => $e->code.' — '.$e->name]))
                    ->helperText('Un ordre de travail sur un équipement suit le SLA de son contrat.')
                    ->visible(fn (Get $get) => filled($get('client_id')))->disabledOn('edit'),
                Select::make('project_id')->label('Projet')->placeholder('—')
                    ->options(fn (Get $get) => Project::query()->where('client_id', $get('client_id'))->where('status', '!=', 'closed')->pluck('code', 'id'))
                    ->helperText('Les heures pointées sur l\'intervention s\'ajoutent au coût du projet.')
                    ->visible(fn (Get $get) => filled($get('client_id'))),
                TextInput::make('title')->label('Objet')->required()->maxLength(190)->columnSpanFull(),
                Select::make('domain')->label('Domaine')->options(Fields::domainOptions(false))->required(),
                Select::make('type')->label('Type')->options(Ticket::TYPES)->default('depannage')->required(),
                Select::make('priority')->label('Priorité')->options(Ticket::PRIORITIES)->default('normal')->required()
                    ->helperText('Délai cible : urgente 4 h, haute 24 h, normale 72 h, basse 7 jours.'),
                Select::make('required_clearance')->label('Habilitation exigée')->options(EmployeeCertification::CLEARANCES)->placeholder('Aucune')
                    ->helperText('Seuls les techniciens dont l\'habilitation est valide à la date de l\'intervention pourront être affectés.'),
                TextInput::make('equipment')->label('Équipement concerné'),
                Textarea::make('description')->label('Description')->required()->rows(4)->columnSpanFull(),
                TextInput::make('site_address')->label('Adresse d\'intervention'),
                Select::make('commune')->label('Commune')->options(array_combine(QuoteForm::COMMUNES, QuoteForm::COMMUNES))->searchable(),
            ])->columns(2),
            Section::make('Planification')->schema([
                DateTimePicker::make('scheduled_at')->label('Date et heure prévues')->seconds(false)->timezone(config('elecinfo.timezone'))->native(false),
                TextInput::make('duration_minutes')->label('Durée estimée (minutes)')->numeric()->minValue(15)->step(15),
            ])->columns(2),
            Section::make('Rapport')->schema([
                Textarea::make('materials')->label('Matériel utilisé')->rows(3),
                Textarea::make('resolution')->label('Travaux réalisés / résolution')->rows(3),
            ])->columns(2)->visibleOn('edit'),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = config('elecinfo.timezone');

        return $schema->components([
            Section::make()->schema([
                TextEntry::make('reference')->label('Référence')->weight('bold'),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Ticket::STATUSES[$state] ?? $state)->color(fn ($state) => self::statusColor($state)),
                TextEntry::make('priority')->label('Priorité')->badge()->formatStateUsing(fn ($state) => Ticket::PRIORITIES[$state] ?? $state)
                    ->color(fn ($state) => ['urgent' => 'danger', 'high' => 'warning'][$state] ?? 'gray'),
                TextEntry::make('due_at')->label('Délai cible')->dateTime('d/m/Y H:i', $tz)->color(fn ($record) => $record->isOverdue() ? 'danger' : null),
                TextEntry::make('title')->label('Objet')->columnSpan(2),
                TextEntry::make('domain')->label('Domaine')->formatStateUsing(fn ($state) => domain_label($state)),
                TextEntry::make('type')->label('Type')->formatStateUsing(fn ($state) => Ticket::TYPES[$state] ?? $state),
                TextEntry::make('description')->label('Description')->columnSpanFull(),
                TextEntry::make('equipment')->label('Équipement')->placeholder('—'),
                TextEntry::make('quote.number')->label('Devis')->placeholder('—'),
                TextEntry::make('scheduled_at')->label('Prévue le')->dateTime('d/m/Y H:i', $tz)->placeholder('À planifier'),
                TextEntry::make('technicians.name')->label('Techniciens')->listWithLineBreaks()->placeholder('Non affectée'),
            ])->columns(4),
            Section::make('Client et lieu')->schema([
                TextEntry::make('client.name')->label('Client'),
                TextEntry::make('client.phone')->label('Téléphone')->copyable()->placeholder('—'),
                TextEntry::make('place')->label('Adresse')->state(fn ($record) => collect([$record->site?->name, $record->site_address ?: $record->site?->address, $record->commune ?: $record->site?->commune])->filter()->implode(', '))->placeholder('—'),
                TextEntry::make('site.access_notes')->label('Accès')->placeholder('—'),
            ])->columns(4),
            Section::make('Rapport')->schema([
                TextEntry::make('materials')->label('Matériel utilisé')->placeholder('—'),
                TextEntry::make('resolution')->label('Résolution')->placeholder('—'),
                TextEntry::make('satisfaction_rating')->label('Évaluation du client')->placeholder('Pas encore évaluée')
                    ->formatStateUsing(fn ($state, $record) => $state.' / 5'.($record->satisfaction_comment ? ' · '.$record->satisfaction_comment : '')),
                TextEntry::make('report_notes')->label('Rapport du technicien')->placeholder('—')->columnSpanFull(),
                TextEntry::make('signed_at')->label('Signature du client')->placeholder('Non signée')
                    ->formatStateUsing(fn ($state, $record) => $record->signed_by_name.' · '.$record->signed_at->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i')),
                TextEntry::make('project.code')->label('Projet')->placeholder('—')
                    ->url(fn ($record) => $record->project_id ? ProjectResource::getUrl('view', ['record' => $record->project_id]) : null),
                TextEntry::make('equipmentItem.code')->label('Équipement (GMAO)')->placeholder('—')
                    ->formatStateUsing(fn ($state, $record) => $state.' · '.$record->equipmentItem?->name)
                    ->url(fn ($record) => $record->equipment_id ? EquipmentResource::getUrl('view', ['record' => $record->equipment_id]) : null),
                TextEntry::make('sla_response_due_at')->label('Arrivée attendue (SLA)')->placeholder('—')
                    ->formatStateUsing(fn ($state, $record) => $state->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i')
                        .($record->maintenanceContract ? ' · contrat '.$record->maintenanceContract->reference : ' · délai standard'))
                    ->visible(fn ($record) => (bool) $record->equipment_id),
                TextEntry::make('arrived_at')->label('Arrivée sur site')->placeholder('Pas encore')->badge()
                    ->formatStateUsing(fn ($state, $record) => $state->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i').' (délai '.num($record->responseMinutes() / 60, 1, 'fr').' h)')
                    ->color(fn ($record) => $record->sla_breached ? 'danger' : 'success')
                    ->visible(fn ($record) => (bool) $record->equipment_id),
                TextEntry::make('sla_breached')->label('SLA')->badge()->state(fn ($record) => $record->sla_breached ? 'Dépassé' : 'Respecté ou en cours')
                    ->color(fn ($record) => $record->sla_breached ? 'danger' : 'gray')->visible(fn ($record) => (bool) $record->equipment_id),
            ])->columns(2),
            AiPanels::ticketSection(),
            Section::make('Pièces jointes')->schema([
                RepeatableEntry::make('attachments')->hiddenLabel()->schema([
                    TextEntry::make('original_name')->hiddenLabel()->url(fn ($record) => route('attachments.show', $record))->openUrlInNewTab(),
                ])->contained(false),
            ])->visible(fn ($record) => $record->attachments()->exists()),
            Section::make('Historique')->schema([
                RepeatableEntry::make('events')->hiddenLabel()->schema([
                    TextEntry::make('created_at')->hiddenLabel()->dateTime('d/m/Y H:i', $tz),
                    TextEntry::make('change')->hiddenLabel()->state(fn ($record) => $record->to_status ? trim((Ticket::STATUSES[$record->from_status] ?? '').' → '.(Ticket::STATUSES[$record->to_status] ?? $record->to_status), ' →') : 'Note'),
                    TextEntry::make('note')->hiddenLabel()->placeholder('—')->columnSpan(2),
                    TextEntry::make('user.name')->hiddenLabel()->placeholder('Client')
                        ->suffix(fn ($record) => $record->visible_to_client ? '' : ' · interne'),
                ])->columns(5),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        $tz = config('elecinfo.timezone');

        return $table->columns([
            TextColumn::make('reference')->label('Référence')->searchable()->weight('bold'),
            TextColumn::make('client.name')->label('Client')->searchable()->description(fn ($record) => $record->title),
            TextColumn::make('priority')->label('Priorité')->badge()->formatStateUsing(fn ($state) => Ticket::PRIORITIES[$state] ?? $state)
                ->color(fn ($state) => ['urgent' => 'danger', 'high' => 'warning'][$state] ?? 'gray'),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Ticket::STATUSES[$state] ?? $state)->color(fn ($state) => self::statusColor($state)),
            TextColumn::make('scheduled_at')->label('Prévue le')->dateTime('d/m/Y H:i', $tz)->sortable()->placeholder('À planifier'),
            TextColumn::make('technicians.name')->label('Techniciens')->listWithLineBreaks()->placeholder('—'),
            IconColumn::make('sla_breached')->label('SLA dépassé')->boolean()->trueColor('danger')->falseIcon('')->toggleable(),
            TextColumn::make('due_at')->label('Délai cible')->dateTime('d/m H:i', $tz)->sortable()
                ->color(fn ($record) => $record->isOverdue() ? 'danger' : null)->description(fn ($record) => $record->isOverdue() ? 'En retard' : null),
        ])->defaultSort('due_at')
            ->filters([
                SelectFilter::make('status')->label('Statut')->options(Ticket::STATUSES)->multiple()
                    ->default(['new', 'planned', 'en_route', 'in_progress', 'on_hold']),
                SelectFilter::make('priority')->label('Priorité')->options(Ticket::PRIORITIES),
                SelectFilter::make('domain')->label('Domaine')->options(Fields::domainOptions(false)),
                Filter::make('overdue')->label('En retard')->query(fn (Builder $q) => $q->whereNotIn('status', ['resolved', 'closed', 'cancelled'])->where('due_at', '<', now())),
                Filter::make('mine')->label('Mes interventions')->query(fn (Builder $q) => $q->whereHas('technicians', fn ($t) => $t->whereKey(auth()->id()))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function statusColor(?string $state): string
    {
        return ['new' => 'danger', 'planned' => 'info', 'en_route' => 'info', 'in_progress' => 'warning', 'on_hold' => 'gray', 'resolved' => 'success', 'closed' => 'success'][$state] ?? 'gray';
    }

    public static function getRelations(): array
    {
        return [
            TicketResource\RelationManagers\TimeEntriesRelationManager::class,
            TicketResource\RelationManagers\UsedMaterialsRelationManager::class,
            TicketResource\RelationManagers\IncidentsRelationManager::class,
        ];
    }

    public static function workflowActions(): array
    {
        $tz = config('elecinfo.timezone');

        return [
            Action::make('status')->label('Changer le statut')->icon('heroicon-o-arrow-path')->color('primary')
                ->visible(fn (Ticket $record) => auth()->user()->can('tickets.update_status') && ! empty(Ticket::TRANSITIONS[$record->status]))
                ->fillForm(fn (Ticket $record) => ['scheduled_at' => $record->scheduled_at, 'materials' => $record->materials, 'visible_to_client' => true])
                ->schema(fn (Ticket $record) => [
                    Select::make('to')->label('Nouveau statut')->required()->live()
                        ->options(collect(Ticket::TRANSITIONS[$record->status])->unique()->mapWithKeys(fn ($s) => [$s => Ticket::STATUSES[$s]])),
                    DateTimePicker::make('scheduled_at')->label('Date et heure prévues')->seconds(false)->timezone($tz)->native(false)
                        ->visible(fn (Get $get) => $get('to') === 'planned')->required(fn (Get $get) => $get('to') === 'planned'),
                    Textarea::make('materials')->label('Matériel utilisé')->rows(2)->visible(fn (Get $get) => $get('to') === 'resolved'),
                    Textarea::make('note')->label(fn (Get $get) => $get('to') === 'resolved' ? 'Travaux réalisés / résolution' : 'Commentaire')
                        ->rows(3)->required(fn (Get $get) => in_array($get('to'), ['resolved', 'on_hold', 'cancelled'], true)),
                    Toggle::make('visible_to_client')->label('Visible par le client (suivi en ligne et e-mail)'),
                ])
                ->action(function (Ticket $record, array $data) {
                    try {
                        if (! empty($data['scheduled_at'])) {
                            $record->scheduled_at = $data['scheduled_at'];
                        }
                        if (($data['to'] ?? null) === 'resolved' && filled($data['materials'] ?? null)) {
                            $record->materials = $data['materials'];
                        }
                        app(TicketService::class)->transition($record, $data['to'], auth()->user(), $data['note'] ?? null, (bool) ($data['visible_to_client'] ?? true));
                        Notification::make()->title('Statut mis à jour : '.Ticket::STATUSES[$data['to']])->success()->send();
                    } catch (ValidationException $e) {
                        $record->refresh();
                        Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
                    }
                }),
            Action::make('assign')->label('Affecter')->icon('heroicon-o-user-group')->color('gray')
                ->visible(fn (Ticket $record) => auth()->user()->can('tickets.assign') && ! in_array($record->status, ['closed', 'cancelled'], true))
                ->fillForm(fn (Ticket $record) => ['technicians' => $record->technicians->pluck('id')->all()])
                ->schema(fn (Ticket $record) => [Select::make('technicians')->label('Techniciens')->multiple()->required()
                    ->options(fn () => app(HrService::class)->technicianOptions($record, Staff::technicians()))
                    ->helperText('Spécialistes du domaine en premier. Congés et habilitations sont vérifiés à la date de l\'intervention.')])
                ->action(fn (Ticket $record, array $data) => InvoiceResource::run(fn () => app(TicketService::class)->assign($record, array_map('intval', $data['technicians']), auth()->user()), 'Affectation enregistrée.')),
            Action::make('assignTeam')->label('Affecter une équipe')->icon('heroicon-o-users')->color('gray')
                ->visible(fn (Ticket $record) => auth()->user()->can('tickets.assign') && ! in_array($record->status, ['closed', 'cancelled'], true) && Team::query()->where('active', true)->exists())
                ->schema([Select::make('team_id')->label('Équipe')->options(fn () => Team::query()->where('active', true)->orderBy('name')->pluck('name', 'id'))->required()])
                ->action(fn (Ticket $record, array $data) => InvoiceResource::run(fn () => app(HrService::class)->assignTeamToTicket($record, Team::query()->findOrFail($data['team_id']), auth()->user()), 'Équipe affectée.')),
            Action::make('note')->label('Ajouter une note')->icon('heroicon-o-chat-bubble-left-ellipsis')->color('gray')
                ->visible(fn () => auth()->user()->can('tickets.update_status') || auth()->user()->can('tickets.manage'))
                ->schema([
                    Textarea::make('note')->label('Note')->required()->rows(3),
                    Toggle::make('visible_to_client')->label('Visible par le client')->default(false),
                ])
                ->action(function (Ticket $record, array $data) {
                    $record->events()->create(['user_id' => auth()->id(), 'note' => $data['note'], 'visible_to_client' => (bool) $data['visible_to_client']]);
                    Audit::log('ticket.note', $record);
                }),
            EditAction::make()->visible(fn (Ticket $record) => auth()->user()->can('tickets.manage') && ! in_array($record->status, ['closed', 'cancelled'], true)),
            Action::make('reportPdf')->label('Rapport PDF')->icon('heroicon-o-document-text')->color('gray')
                ->action(function (Ticket $record) {
                    $pdf = app(InterventionReportPdf::class);

                    return response()->streamDownload(fn () => print ($pdf->render($record)), $pdf->filename($record), ['Content-Type' => 'application/pdf']);
                }),
        ];
    }
}
