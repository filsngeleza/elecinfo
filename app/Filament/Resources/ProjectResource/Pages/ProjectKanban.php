<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource;
use App\Models\ProjectTask;
use App\Services\ProjectService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;

/** Tableau Kanban des tâches : un glisser-déposer change le statut (avertissement si une tâche amont n'est pas finie). */
class ProjectKanban extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ProjectResource::class;

    protected string $view = 'filament.projects.kanban';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(ProjectResource::canView($this->record), 403);
    }

    public function getTitle(): string
    {
        return 'Kanban · '.$this->record->code;
    }

    public function canMove(): bool
    {
        return auth()->user()->can('projects.manage') && ! $this->record->isClosed();
    }

    public function setStatus(int $taskId, string $status): void
    {
        abort_unless($this->canMove(), 403);
        $task = ProjectTask::query()->where('project_id', $this->record->id)->findOrFail($taskId);
        $warnings = app(ProjectService::class)->setTaskStatus($task, $status, auth()->user());
        if ($warnings) {
            Notification::make()->title('Statut changé, avec un avertissement')->body(implode(' ', $warnings))->warning()->send();
        }
    }

    public function getColumns(): array
    {
        $tasks = $this->record->tasks()->with(['assignee', 'phase', 'predecessors'])->get()->groupBy('status');

        return collect(ProjectTask::STATUSES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'items' => $tasks[$key] ?? collect()])->values()->all();
    }
}
