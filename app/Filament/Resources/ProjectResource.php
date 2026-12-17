<?php

namespace App\Filament\Resources;

use App\Models\Client;
use App\Models\ClientSite;
use App\Models\Project;
use App\Models\Quote;
use App\Models\Team;
use App\Models\User;
use App\Services\HrService;
use App\Services\ProjectAutomation;
use App\Services\ProjectService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Gestion des projets (M05) : fiche et tableau de bord, WBS, tâches, Gantt, Kanban, jalons, ressources,
 * budget figé et révisions, dépenses, risques, modifications, réception et clôture.
 */
class ProjectResource extends BaseResource
{
    protected static ?string $model = Project::class;

    protected static ?string $viewPermission = 'projects.view';

    protected static ?string $managePermission = 'projects.manage';

    protected static string|\UnitEnum|null $navigationGroup = 'Projets';

    protected static ?string $navigationLabel = 'Projets';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-group';

    protected static ?string $modelLabel = 'projet';

    protected static ?string $recordTitleAttribute = 'code';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['client', 'manager'])->visibleTo(auth()->user());
    }

    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record) && ! $record->isClosed();
    }

    public static function canDelete(Model $record): bool
    {
        return parent::canDelete($record) && $record->status === 'draft';
    }

    public static function getRelations(): array
    {
        return [
            ProjectResource\RelationManagers\PhasesRelationManager::class,
            ProjectResource\RelationManagers\TasksRelationManager::class,
            ProjectResource\RelationManagers\MilestonesRelationManager::class,
            ProjectResource\RelationManagers\MembersRelationManager::class,
            ProjectResource\RelationManagers\ToolBookingsRelationManager::class,
            ProjectResource\RelationManagers\BudgetLinesRelationManager::class,
            ProjectResource\RelationManagers\ExpensesRelationManager::class,
            ProjectResource\RelationManagers\RisksRelationManager::class,
            ProjectResource\RelationManagers\ChangeRequestsRelationManager::class,
            ProjectResource\RelationManagers\AcceptancesRelationManager::class,
            ProjectResource\RelationManagers\DocumentsRelationManager::class,
            ProjectResource\RelationManagers\ReportsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return parent::getPages() + [
            'gantt' => ProjectResource\Pages\ProjectGantt::route('/{record}/gantt'),
            'kanban' => ProjectResource\Pages\ProjectKanban::route('/{record}/kanban'),
        ];
    }

    public static function staffOptions(): array
    {
        return User::query()->where('is_staff', true)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Projet')->schema([
                Select::make('type')->label('Type')->options(Project::TYPES)->required()
                    ->disabledOn('edit')->helperText('Les phases standard du type sont créées automatiquement.'),
                TextInput::make('title')->label('Intitulé')->required()->maxLength(190)->columnSpan(2),
                Select::make('client_id')->label('Client')->options(fn () => Client::query()->orderBy('name')->pluck('name', 'id'))->searchable()->required()->live(),
                Select::make('client_site_id')->label('Site')->options(fn (Get $get) => ClientSite::query()->where('client_id', $get('client_id'))->pluck('name', 'id'))->placeholder('—'),
                Select::make('quote_id')->label('Devis accepté')->placeholder('—')
                    ->options(fn (Get $get) => Quote::query()->where('client_id', $get('client_id'))->whereIn('status', ['accepted', 'converted'])->get()->mapWithKeys(fn ($q) => [$q->id => $q->displayNumber().' — '.$q->title])),
                Select::make('manager_id')->label('Chef de projet')->options(fn () => static::staffOptions())->searchable()->default(fn () => auth()->id()),
                Select::make('currency')->label('Devise')->options(['USD' => 'USD', 'CDF' => 'CDF'])->default('USD')->required(),
                TextInput::make('contract_amount')->label('Montant vendu HT')->numeric()->minValue(0)->default(0)
                    ->disabled(fn (?Project $record) => $record?->isBudgetFrozen() || ! auth()->user()->can('projects.budget'))
                    ->helperText('Après validation du budget, il n\'évolue que par les modifications validées par le client.'),
                DatePicker::make('start_date')->label('Début')->native(false),
                DatePicker::make('end_date')->label('Fin prévue')->native(false)->helperText('Recalculée d\'après les tâches.'),
                Select::make('report_frequency')->label('Rapport périodique')->options(['weekly' => 'Hebdomadaire (lundi)', 'monthly' => 'Mensuel (1er du mois)', 'none' => 'Aucun'])->default('weekly')->required(),
            ])->columns(3),
            Section::make('Objectifs et périmètre')->schema([
                Textarea::make('objectives')->label('Objectifs')->rows(3),
                Textarea::make('scope')->label('Périmètre')->rows(3),
                Textarea::make('deliverables')->label('Livrables')->rows(3),
                Textarea::make('acceptance_criteria')->label('Critères de réception')->rows(3),
            ])->columns(2),
        ])->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextEntry::make('code')->label('Code')->weight('bold'),
                TextEntry::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Project::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['active' => 'info', 'on_hold' => 'warning', 'accepted' => 'success', 'closed' => 'gray'][$state] ?? 'gray'),
                TextEntry::make('type')->label('Type')->formatStateUsing(fn ($state) => Project::TYPES[$state] ?? $state),
                TextEntry::make('client.name')->label('Client')->url(fn ($record) => ClientResource::getUrl('view', ['record' => $record->client_id])),
                TextEntry::make('manager.name')->label('Chef de projet')->placeholder('—'),
                TextEntry::make('quote_id')->label('Devis')->placeholder('—')->formatStateUsing(fn ($record) => $record->quote?->displayNumber())
                    ->url(fn ($record) => $record->quote_id ? QuoteResource::getUrl('view', ['record' => $record->quote_id]) : null),
                TextEntry::make('start_date')->label('Début')->date('d/m/Y')->placeholder('—'),
                TextEntry::make('end_date')->label('Fin prévue')->date('d/m/Y')->placeholder('—')
                    ->suffix(fn ($record) => $record->baseline_end_date && $record->end_date && ! $record->end_date->equalTo($record->baseline_end_date) ? ' (référence '.$record->baseline_end_date->format('d/m/Y').')' : ''),
                TextEntry::make('contract_amount')->label('Montant vendu HT')->formatStateUsing(fn ($state, $record) => money($state, $record->currency, 'fr'))
                    ->visible(fn () => auth()->user()->can('projects.budget') || auth()->user()->can('projects.view_all')),
                TextEntry::make('budget_frozen_at')->label('Budget validé le')->dateTime('d/m/Y', config('elecinfo.timezone'))->placeholder('Non validé'),
            ])->columns(5),
            Section::make('Tableau de bord')->schema([
                ViewEntry::make('dashboard')->hiddenLabel()->view('filament.projects.dashboard'),
            ]),
            Section::make('Objectifs et périmètre')->schema([
                TextEntry::make('objectives')->label('Objectifs')->placeholder('—'),
                TextEntry::make('scope')->label('Périmètre')->placeholder('—'),
                TextEntry::make('deliverables')->label('Livrables')->placeholder('—'),
                TextEntry::make('acceptance_criteria')->label('Critères de réception')->placeholder('—'),
            ])->columns(2)->collapsible(),
            Section::make('Clôture')->schema([
                TextEntry::make('closed_at')->label('Clos le')->dateTime('d/m/Y', config('elecinfo.timezone')),
                TextEntry::make('closing_summary')->label('Bilan')->columnSpan(2),
                TextEntry::make('lessons_learned')->label('Retour d\'expérience')->columnSpan(2)->placeholder('—'),
                ViewEntry::make('final_figures')->label('Bilan financier figé')->view('filament.projects.final-figures')->columnSpanFull(),
            ])->columns(5)->visible(fn ($record) => $record->isClosed()),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('code')->label('Code')->searchable(['code', 'title'])->description(fn ($record) => $record->title)->sortable(),
            TextColumn::make('client.name')->label('Client')->searchable(),
            TextColumn::make('type')->label('Type')->formatStateUsing(fn ($state) => Project::TYPES[$state] ?? $state)->toggleable(),
            TextColumn::make('manager.name')->label('Chef de projet')->toggleable(),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => Project::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['active' => 'info', 'on_hold' => 'warning', 'accepted' => 'success', 'closed' => 'gray'][$state] ?? 'gray'),
            TextColumn::make('end_date')->label('Fin prévue')->date('d/m/Y')->sortable()
                ->color(fn ($record) => $record->end_date && $record->baseline_end_date && $record->end_date->gt($record->baseline_end_date) ? 'danger' : null),
        ])->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Statut')->options(Project::STATUSES),
                SelectFilter::make('type')->label('Type')->options(Project::TYPES),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    /** Exécute une action métier et affiche l'erreur de règle s'il y en a une. */
    public static function attempt(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->title($ok)->success()->send();
        } catch (ValidationException $e) {
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
        }
    }

    public static function headerActions(): array
    {
        $svc = fn (): ProjectService => app(ProjectService::class);

        return [
            Action::make('gantt')->label('Gantt')->icon('heroicon-o-chart-bar')->color('gray')
                ->url(fn (Project $record) => static::getUrl('gantt', ['record' => $record])),
            Action::make('kanban')->label('Kanban')->icon('heroicon-o-view-columns')->color('gray')
                ->url(fn (Project $record) => static::getUrl('kanban', ['record' => $record])),
            EditAction::make(),
            Action::make('freezeBudget')->label('Valider le budget')->icon('heroicon-o-lock-closed')->color('primary')
                ->visible(fn (Project $record) => ! $record->isBudgetFrozen() && ! $record->isClosed() && auth()->user()->can('projects.budget'))
                ->requiresConfirmation()->modalDescription('Le budget initial et la date de fin de référence seront figés. Ensuite, chaque changement de budget sera une révision tracée.')
                ->action(fn (Project $record) => static::attempt(fn () => $svc()->freezeBudget($record, auth()->user()), 'Budget validé.')),
            Action::make('report')->label('Rapport PDF')->icon('heroicon-o-document-chart-bar')->color('gray')
                ->schema([
                    DatePicker::make('start')->label('Du')->native(false)->required()->default(fn () => today()->subDays(6)),
                    DatePicker::make('end')->label('Au')->native(false)->required()->default(fn () => today()),
                ])
                ->action(function (Project $record, array $data) {
                    $report = app(ProjectAutomation::class)->generate($record, Carbon::parse($data['start']), Carbon::parse($data['end']), false, auth()->id());
                    Notification::make()->title('Rapport produit.')->success()
                        ->actions([Action::make('dl')->label('Télécharger')->url(route('projects.reports.download', $report))])->send();
                }),
            Action::make('assignTeam')->label('Affecter une équipe')->icon('heroicon-o-users')->color('gray')
                ->visible(fn (Project $record) => ! $record->isClosed() && auth()->user()->can('projects.manage') && Team::query()->where('active', true)->exists())
                ->schema([
                    Select::make('team_id')->label('Équipe')->options(fn () => Team::query()->where('active', true)->orderBy('name')->pluck('name', 'id'))->required(),
                    DatePicker::make('from')->label('Du')->native(false)->required()->default(fn (Project $record) => $record->start_date ?? today()),
                    DatePicker::make('to')->label('Au')->native(false)->required()->afterOrEqual('from')->default(fn (Project $record) => $record->end_date ?? today()->addMonth()),
                    TextInput::make('allocation')->label('Allocation (%)')->numeric()->integer()->minValue(10)->maxValue(100)->default(100)->required(),
                ])
                ->action(fn (Project $record, array $data) => static::attempt(fn () => app(HrService::class)->assignTeamToProject($record, Team::query()->findOrFail($data['team_id']),
                    Carbon::parse($data['from'])->toDateString(), Carbon::parse($data['to'])->toDateString(), auth()->user(), (int) $data['allocation']), 'Équipe affectée au projet.')),
            Action::make('close')->label('Clôturer')->icon('heroicon-o-archive-box')->color('danger')
                ->visible(fn (Project $record) => ! $record->isClosed() && auth()->user()->can('projects.close'))
                ->modalDescription('Un projet clos est en lecture seule et son bilan financier est figé.')
                ->schema([
                    Textarea::make('summary')->label('Bilan')->required()->rows(4),
                    Textarea::make('lessons')->label('Retour d\'expérience')->rows(4),
                ])
                ->action(fn (Project $record, array $data) => static::attempt(fn () => $svc()->close($record, $data['summary'], (string) ($data['lessons'] ?? ''), auth()->user()), 'Projet clos.')),
        ];
    }

    /** Lignes du formulaire de PV de réception. */
    public static function reserveRepeater(): Repeater
    {
        return Repeater::make('reserves')->label('Réserves')->simple(TextInput::make('description')->required()->maxLength(190))->defaultItems(0)->addActionLabel('Ajouter une réserve');
    }
}
