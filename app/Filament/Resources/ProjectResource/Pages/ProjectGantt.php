<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource;
use App\Models\ProjectTask;
use App\Services\ProjectService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Diagramme de Gantt : barres par tâche, dépendances, chemin critique, jalons.
 * Glisser une barre (ou saisir une date) déplace la tâche ; ses successeurs et la date de fin du projet suivent.
 */
class ProjectGantt extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ProjectResource::class;

    protected string $view = 'filament.projects.gantt';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(ProjectResource::canView($this->record), 403);
    }

    public function getTitle(): string
    {
        return 'Gantt · '.$this->record->code;
    }

    public function canMove(): bool
    {
        return auth()->user()->can('projects.manage') && ! $this->record->isClosed();
    }

    public function moveTask(int $taskId, string $date): void
    {
        abort_unless($this->canMove(), 403);
        $task = ProjectTask::query()->where('project_id', $this->record->id)->findOrFail($taskId);
        try {
            app(ProjectService::class)->moveTask($task, Carbon::parse($date), auth()->user());
            $this->record->refresh();
            Notification::make()->title('Tâche déplacée ; les tâches suivantes et la date de fin sont recalculées.')->success()->send();
        } catch (ValidationException $e) {
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
        }
    }

    public function getGantt(): array
    {
        $tasks = $this->record->tasks()->with(['predecessors:id,name', 'phase', 'assignee'])->get();
        $milestones = $this->record->milestones;
        $dates = $tasks->flatMap(fn ($t) => [$t->start_date, $t->end_date])->merge($milestones->pluck('due_date'))->filter();
        $start = ($dates->min() ?? today())->copy()->startOfWeek();
        $end = ($dates->max() ?? today()->addWeeks(4))->copy()->endOfWeek();
        $days = (int) $start->diffInDays($end) + 1;

        return [
            'start' => $start, 'days' => $days, 'tasks' => $tasks, 'milestones' => $milestones,
            'critical' => app(ProjectService::class)->criticalPath($this->record),
            'today' => (int) $start->diffInDays(today(), false),
        ];
    }
}
