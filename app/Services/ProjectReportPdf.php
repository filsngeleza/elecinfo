<?php

namespace App\Services;

use App\Models\Project;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;

/** Rapport périodique de projet (M05) : objectifs, avancement, budget, jalons, risques, modifications. */
class ProjectReportPdf
{
    public function render(Project $project, Carbon $start, Carbon $end): string
    {
        $fontCache = storage_path('app/dompdf');
        if (! is_dir($fontCache)) {
            mkdir($fontCache, 0755, true);
        }
        $svc = app(ProjectService::class);
        $project->loadMissing(['client', 'manager', 'milestones', 'risks', 'changeRequests']);

        return Pdf::loadView('pdf.project-report', [
            'p' => $project, 'start' => $start, 'end' => $end, 'company' => company(),
            'logo' => 'data:image/png;base64,'.base64_encode((string) file_get_contents(resource_path('pdf/logo.png'))),
            'progress' => $svc->progress($project), 'variance' => $svc->varianceByPhase($project),
            'doneTasks' => $project->tasks()->where('status', 'done')->whereBetween('updated_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])->get(),
            'lateTasks' => $project->tasks()->where('status', '!=', 'done')->whereDate('end_date', '<', today())->get(),
            'expenses' => $project->expenses()->whereBetween('spent_on', [$start->toDateString(), $end->toDateString()])->sum('amount'),
        ])->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'fontDir' => $fontCache, 'fontCache' => $fontCache])
            ->output();
    }
}
