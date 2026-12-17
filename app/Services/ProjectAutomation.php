<?php

namespace App\Services;

use App\Filament\Resources\ProjectResource;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectReport;
use App\Models\ProjectTask;
use App\Notifications\StaffAlert;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Tâches automatiques des projets, sans processus permanent (hébergement OVH) :
 * exécutées par la tâche planifiée horaire si elle existe, sinon au plus une fois par heure lors d'une visite du back-office.
 *  - alerte de retard au chef de projet, le jour même, une seule fois par tâche ou jalon et par jour ;
 *  - rapport périodique PDF produit à la date prévue.
 */
class ProjectAutomation
{
    public function tickIfDue(): void
    {
        if (Cache::add('projects.tick', now()->toIso8601String(), 3600)) {
            try {
                $this->run();
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** @return array{alerts: int, reports: int} */
    public function run(): array
    {
        return ['alerts' => $this->sendLateAlerts(), 'reports' => $this->generateDueReports()];
    }

    public function sendLateAlerts(): int
    {
        $today = today(config('elecinfo.timezone'));
        $sent = 0;
        $late = ProjectTask::query()->where('status', '!=', 'done')->whereDate('end_date', '<', $today)
            ->where(fn ($q) => $q->whereNull('late_alerted_on')->orWhereDate('late_alerted_on', '<', $today))
            ->whereHas('project', fn ($q) => $q->whereIn('status', ['draft', 'active', 'on_hold']))->with('project.manager')->get();
        foreach ($late as $task) {
            $sent += $this->alert($task->project, __('Tâche en retard : :name', ['name' => $task->name]),
                __('Projet :code : fin prévue le :date, statut « :status ».', ['code' => $task->project->code, 'date' => $task->end_date->format('d/m/Y'), 'status' => ProjectTask::STATUSES[$task->status] ?? $task->status]));
            $task->forceFill(['late_alerted_on' => $today])->saveQuietly();
        }
        $milestones = ProjectMilestone::query()->whereNull('reached_at')->whereDate('due_date', '<', $today)
            ->where(fn ($q) => $q->whereNull('late_alerted_on')->orWhereDate('late_alerted_on', '<', $today))
            ->whereHas('project', fn ($q) => $q->whereIn('status', ['draft', 'active', 'on_hold']))->with('project.manager')->get();
        foreach ($milestones as $m) {
            $sent += $this->alert($m->project, __('Jalon dépassé : :name', ['name' => $m->name]),
                __('Projet :code : jalon prévu le :date et non atteint.', ['code' => $m->project->code, 'date' => $m->due_date->format('d/m/Y')]));
            $m->forceFill(['late_alerted_on' => $today])->saveQuietly();
        }

        return $sent;
    }

    private function alert(Project $project, string $title, string $body): int
    {
        if (! $project->manager) {
            return 0;
        }
        try {
            $project->manager->notify(new StaffAlert($title, $body, ProjectResource::getUrl('view', ['record' => $project])));
        } catch (Throwable $e) {
            report($e); // e-mail indisponible : la notification du back-office est déjà enregistrée ou sera retentée demain
        }

        return 1;
    }

    public function generateDueReports(): int
    {
        $today = today(config('elecinfo.timezone'));
        $n = 0;
        $due = Project::query()->whereIn('status', ['active', 'on_hold'])->where('report_frequency', '!=', 'none')
            ->whereNotNull('next_report_on')->whereDate('next_report_on', '<=', $today)->get();
        foreach ($due as $project) {
            $end = $project->next_report_on->copy()->subDay();
            $start = $project->report_frequency === 'monthly' ? $end->copy()->startOfMonth() : $end->copy()->subDays(6);
            $this->generate($project, $start, $end, true);
            $project->update(['next_report_on' => app(ProjectService::class)->nextReportDate($project->report_frequency, $today)]);
            $n++;
        }

        return $n;
    }

    public function generate(Project $project, Carbon $start, Carbon $end, bool $automatic, ?int $userId = null): ProjectReport
    {
        $pdf = app(ProjectReportPdf::class)->render($project, $start, $end);
        $path = 'private/projects/'.$project->id.'/rapport-'.$end->format('Y-m-d').'-'.substr(bin2hex(random_bytes(4)), 0, 8).'.pdf';
        Storage::disk('local')->put($path, $pdf);

        return $project->reports()->create(['period_start' => $start, 'period_end' => $end, 'path' => $path, 'automatic' => $automatic, 'user_id' => $userId]);
    }
}
