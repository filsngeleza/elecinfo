<?php

namespace App\Filament\Resources\ProjectResource\RelationManagers;

use App\Filament\Resources\ProjectResource;
use App\Models\ProjectTask;
use App\Services\ProjectService;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Tâches : responsable, dates, charge, dépendances (avertissement si une tâche amont n'est pas finie), statut. */
class TasksRelationManager extends ProjectRelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $title = 'Tâches';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Tâche')->required()->maxLength(190)->columnSpan(2),
            Select::make('project_phase_id')->label('Lot')->options(fn () => $this->getOwnerRecord()->phases()->pluck('name', 'id'))->required(),
            Select::make('assignee_id')->label('Responsable')->options(fn () => ProjectResource::staffOptions())->searchable(),
            DatePicker::make('start_date')->label('Début')->native(false)->required()->default(fn () => $this->getOwnerRecord()->start_date ?? today()),
            DatePicker::make('end_date')->label('Fin')->native(false)->required()->afterOrEqual('start_date'),
            TextInput::make('planned_hours')->label('Charge (heures)')->numeric()->minValue(0)->default(0),
            Select::make('status')->label('Statut')->options(ProjectTask::STATUSES)->default('todo')->required(),
            TextInput::make('progress')->label('Avancement %')->numeric()->minValue(0)->maxValue(100)->default(0),
            Select::make('dependencies')->label('Dépend de')->multiple()->dehydrated(false)
                ->options(fn ($record) => $this->getOwnerRecord()->tasks()->when($record, fn ($q) => $q->whereKeyNot($record->id))->pluck('name', 'id'))
                ->afterStateHydrated(fn ($component, $record) => $component->state($record?->predecessors()->pluck('project_tasks.id')->all() ?? []))
                ->columnSpan(2),
        ])->columns(4);
    }

    private function syncDependencies(ProjectTask $task): void
    {
        $ids = array_map('intval', $this->mountedActionsData[0]['dependencies'] ?? []);
        $svc = app(ProjectService::class);
        try {
            $task->predecessors()->detach(array_diff($task->predecessors()->pluck('project_tasks.id')->all(), $ids));
            foreach ($ids as $id) {
                $svc->addDependency($task, ProjectTask::query()->findOrFail($id));
            }
            $svc->refreshEndDate($task->project);
            if ($w = $svc->dependencyWarnings($task->fresh())) {
                Notification::make()->title('Attention aux dépendances')->body(implode(' ', $w))->warning()->send();
            }
        } catch (ValidationException $e) {
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
        }
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Tâche')->searchable()->description(fn ($record) => $record->phase?->name),
            TextColumn::make('assignee.name')->label('Responsable')->placeholder('—'),
            TextColumn::make('start_date')->label('Début')->date('d/m/Y')->sortable(),
            TextColumn::make('end_date')->label('Fin')->date('d/m/Y')->color(fn ($record) => $record->isLate() ? 'danger' : null),
            TextColumn::make('predecessors.name')->label('Après')->badge()->placeholder('—'),
            TextColumn::make('status')->label('Statut')->badge()->formatStateUsing(fn ($state) => ProjectTask::STATUSES[$state] ?? $state)
                ->color(fn ($state) => ['in_progress' => 'info', 'blocked' => 'danger', 'done' => 'success'][$state] ?? 'gray'),
            TextColumn::make('progress')->label('%')->suffix(' %'),
        ])->defaultSort('start_date')
            ->filters([SelectFilter::make('status')->label('Statut')->options(ProjectTask::STATUSES)])
            ->headerActions([CreateAction::make()->after(fn (Model $record) => $this->syncDependencies($record))])
            ->recordActions([EditAction::make()->after(fn (Model $record) => $this->syncDependencies($record)), DeleteAction::make()]);
    }
}
