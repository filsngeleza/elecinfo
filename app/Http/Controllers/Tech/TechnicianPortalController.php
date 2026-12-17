<?php

namespace App\Http\Controllers\Tech;

use App\Http\Controllers\Controller;
use App\Models\ClientSite;
use App\Models\Document;
use App\Models\PriceItem;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\Ticket;
use App\Models\TicketTimeEntry;
use App\Services\InterventionReportPdf;
use App\Services\TechnicianService;
use App\Support\DocumentAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Portail technicien (M13) : application mobile qui fonctionne aussi hors connexion.
 * Le technicien ne voit que ses missions ; les données client non nécessaires (e-mail, montants) ne sont pas transmises.
 */
class TechnicianPortalController extends Controller
{
    public function __construct(private TechnicianService $svc) {}

    private function authorizeTech(Request $request): void
    {
        $u = $request->user();
        abort_unless($u && $u->is_staff && $u->is_active !== false && $u->can('tickets.update_status'), 403);
    }

    public function app(Request $request): View
    {
        $this->authorizeTech($request);

        return view('tech.app', ['user' => $request->user()]);
    }

    public function data(Request $request): JsonResponse
    {
        $this->authorizeTech($request);
        $tech = $request->user();
        $missions = $this->svc->missions($tech);
        $running = TicketTimeEntry::query()->where('user_id', $tech->id)->whereNull('ended_at')->first();

        return response()->json([
            'user' => ['id' => $tech->id, 'name' => $tech->name],
            'generated_at' => now()->toIso8601String(),
            'running' => $running ? ['ticket_id' => $running->ticket_id, 'started_at' => $running->started_at->toIso8601String()] : null,
            'missions' => $missions->map(fn (Ticket $t) => $this->mission($t, $tech))->values(),
            'tasks' => ProjectTask::query()->where('assignee_id', $tech->id)->where('status', '!=', 'done')
                ->whereDate('start_date', '<=', today()->addDays(30))->with('project:id,code,title,status')->orderBy('start_date')->get()
                ->filter(fn ($t) => $t->project && $t->project->status !== 'closed')
                ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'project' => $t->project->code.' · '.$t->project->title, 'start' => $t->start_date->toDateString(), 'end' => $t->end_date->toDateString(), 'status' => $t->status])->values(),
            'price_items' => PriceItem::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'unit']),
            'statuses' => Ticket::STATUSES,
        ]);
    }

    private function mission(Ticket $t, $tech): array
    {
        $docs = Document::query()
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('documentable_type', $t->getMorphClass())->where('documentable_id', $t->id))
                ->when($t->client_site_id, fn ($q) => $q->orWhere(fn ($w) => $w->where('documentable_type', (new ClientSite)->getMorphClass())->where('documentable_id', $t->client_site_id)))
                ->when($t->project_id, fn ($q) => $q->orWhere(fn ($w) => $w->where('documentable_type', (new Project)->getMorphClass())->where('documentable_id', $t->project_id))))
            ->get()->filter(fn ($d) => DocumentAccess::canView($tech, $d));

        return [
            'id' => $t->id, 'reference' => $t->reference, 'title' => $t->title, 'description' => $t->description,
            'status' => $t->status, 'priority' => $t->priority, 'type' => $t->type, 'equipment' => $t->equipment,
            'scheduled_at' => $t->scheduled_at?->toIso8601String(),
            'client' => ['name' => $t->client?->name, 'phone' => $t->client?->phone],
            'site' => [
                'name' => $t->site?->name, 'address' => $t->site?->address ?? $t->site_address, 'commune' => $t->site?->commune ?? $t->commune,
                'access_notes' => $t->site?->access_notes, 'lat' => $t->site?->latitude, 'lng' => $t->site?->longitude,
            ],
            'project' => $t->project?->code,
            'history' => Ticket::query()->where('client_id', $t->client_id)->whereKeyNot($t->id)->latest()->limit(5)->get(['reference', 'title', 'status', 'created_at'])
                ->map(fn ($h) => ['reference' => $h->reference, 'title' => $h->title, 'status' => Ticket::STATUSES[$h->status] ?? $h->status, 'date' => $h->created_at->toDateString()]),
            'documents' => $docs->map(fn ($d) => ['id' => $d->id, 'title' => $d->title, 'category' => Document::CATEGORIES[$d->category] ?? $d->category, 'url' => route('documents.download', $d)])->values(),
            'allowed' => array_values(array_intersect(Ticket::TRANSITIONS[$t->status] ?? [], TechnicianService::TECH_STATUSES)),
            'materials' => $t->usedMaterials()->get()->map(fn ($m) => ['description' => $m->description, 'quantity' => (float) $m->quantity, 'unit' => $m->unit, 'status' => $m->status]),
            'minutes' => (int) $t->timeEntries()->where('user_id', $tech->id)->sum('minutes'),
            'photos' => $t->attachments()->where('mime', 'like', 'image/%')->count(),
            'report' => $t->report_notes,
            'signed' => $t->isSigned(), 'signed_by' => $t->signed_by_name,
            'report_url' => route('tech.report', $t),
        ];
    }

    public function sync(Request $request): JsonResponse
    {
        $this->authorizeTech($request);
        $ops = $request->validate(['ops' => ['required', 'array', 'max:50'], 'ops.*' => ['array']])['ops'];

        return response()->json(['results' => array_map(fn ($op) => $this->svc->apply($request->user(), $op), $ops)]);
    }

    public function report(Request $request, Ticket $ticket): Response
    {
        $this->authorizeTech($request);
        $this->svc->assertAssigned($request->user(), $ticket);
        $pdf = app(InterventionReportPdf::class);

        return response($pdf->render($ticket), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$pdf->filename($ticket).'"']);
    }
}
