<?php

namespace App\Http\Controllers;

use App\Filament\Resources\ProjectResource;
use App\Models\ProjectReport;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Téléchargement d'un rapport de projet : réservé aux personnes qui voient le projet. */
class ProjectReportController extends Controller
{
    public function __invoke(ProjectReport $report): StreamedResponse
    {
        $user = auth()->user();
        abort_unless($user?->is_staff && $user->can('projects.view') && \App\Models\Project::query()->visibleTo($user)->whereKey($report->project_id)->exists(), 403);
        abort_unless(Storage::disk('local')->exists($report->path), 404);

        return Storage::disk('local')->download($report->path, $report->project->code.'_rapport_'.$report->period_end->format('Y-m-d').'.pdf');
    }
}
