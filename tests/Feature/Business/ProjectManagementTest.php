<?php

namespace Tests\Feature\Business;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectBudgetLine;
use App\Models\ProjectChangeRequest;
use App\Models\ProjectMilestone;
use App\Models\ProjectTask;
use App\Models\ProjectToolBooking;
use App\Models\Quote;
use App\Models\Tool;
use App\Notifications\StaffAlert;
use App\Services\DocumentService;
use App\Services\ProjectAutomation;
use App\Services\ProjectService;
use App\Support\DocumentAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Règles métier de la gestion des projets (M05). */
class ProjectManagementTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    private ProjectService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->svc = app(ProjectService::class);
        Carbon::setTestNow('2027-03-10 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function project(array $attrs = []): Project
    {
        $pm = $attrs['manager'] ?? $this->staff('chef_projet');
        unset($attrs['manager']);

        return $this->svc->create(['type' => 'photovoltaique', 'title' => 'Installation solaire', 'client_id' => $this->client()->id, 'manager_id' => $pm->id, 'start_date' => '2027-03-01', ...$attrs], $pm);
    }

    private function task(Project $p, string $name, string $start, string $end, array $attrs = []): ProjectTask
    {
        return $p->tasks()->create(['name' => $name, 'project_phase_id' => $p->phases()->first()->id, 'start_date' => $start, 'end_date' => $end, ...$attrs]);
    }

    public function test_project_gets_a_yearly_code_and_the_standard_phases_of_its_type(): void
    {
        $a = $this->project();
        $b = $this->project(['type' => 'informatique']);

        $this->assertSame('PRJ-2027-001', $a->code);
        $this->assertSame('PRJ-2027-002', $b->code);
        $this->assertSame(Project::PHASE_TEMPLATES['photovoltaique'], $a->phases()->pluck('name')->all());
        $this->assertSame(Project::PHASE_TEMPLATES['informatique'], $b->phases()->pluck('name')->all());
        $this->assertSame('2027-03-08', $a->next_report_on->toDateString()); // lundi qui suit le début (1er mars)
    }

    public function test_project_is_created_only_from_an_accepted_quote_and_only_once(): void
    {
        $by = $this->staff('chef_projet');
        $client = $this->client();
        $quote = Quote::query()->create(['group_uuid' => (string) Str::uuid(), 'client_id' => $client->id, 'title' => 'Kit solaire 5 kVA', 'currency' => 'USD', 'status' => 'sent', 'subtotal' => 4200, 'total' => 4200, 'created_by' => $by->id]);

        try {
            $this->svc->createFromQuote($quote, 'photovoltaique', $by);
            $this->fail('Un devis non accepté ne doit pas devenir un projet.');
        } catch (ValidationException) {
        }

        $quote->update(['status' => 'accepted']);
        $project = $this->svc->createFromQuote($quote, 'photovoltaique', $by);
        $this->assertSame($client->id, $project->client_id);
        $this->assertEquals(4200, (float) $project->contract_amount);
        $this->assertSame('Kit solaire 5 kVA', $project->title);

        $this->expectException(ValidationException::class);
        $this->svc->createFromQuote($quote, 'photovoltaique', $by);
    }

    public function test_dependent_task_warns_and_moving_a_task_shifts_successors_and_end_date(): void
    {
        $p = $this->project();
        $pm = $p->manager;
        $a = $this->task($p, 'Étude', '2027-03-01', '2027-03-05');
        $b = $this->task($p, 'Pose', '2027-03-08', '2027-03-10');
        $c = $this->task($p, 'Mise en service', '2027-03-11', '2027-03-11');
        $this->svc->addDependency($b, $a);
        $this->svc->addDependency($c, $b);

        $warnings = $this->svc->setTaskStatus($b->fresh(), 'in_progress', $pm);
        $this->assertNotEmpty($warnings, 'Démarrer une tâche dont l\'amont n\'est pas fini doit avertir.');
        $this->assertSame('in_progress', $b->fresh()->status, 'L\'avertissement ne bloque pas.');

        $this->svc->moveTask($a->fresh(), '2027-03-08', $pm); // +7 jours
        $b->refresh();
        $c->refresh();
        $this->assertSame('2027-03-13', $b->start_date->toDateString());
        $this->assertSame('2027-03-15', $b->end_date->toDateString(), 'La durée est conservée.');
        $this->assertSame('2027-03-16', $c->start_date->toDateString());
        $this->assertSame('2027-03-16', $p->fresh()->end_date->toDateString());
        $this->assertSame([$a->id, $b->id, $c->id], $this->svc->criticalPath($p));

        $this->expectException(ValidationException::class);
        $this->svc->addDependency($a->fresh(), $c->fresh()); // boucle
    }

    public function test_overdue_milestone_is_in_alert_and_manager_is_notified_once_a_day(): void
    {
        Notification::fake();
        $p = $this->project();
        $p->update(['status' => 'active']);
        $m = $p->milestones()->create(['name' => 'Matériel livré', 'due_date' => '2027-03-08']);
        $this->task($p, 'Pose', '2027-03-01', '2027-03-09');
        $this->assertTrue($m->isOverdue());

        $this->assertSame(2, app(ProjectAutomation::class)->sendLateAlerts());
        $this->assertSame(0, app(ProjectAutomation::class)->sendLateAlerts(), 'Une seule alerte par jour.');
        Notification::assertSentTo($p->manager, StaffAlert::class, 2);

        $m->update(['reached_at' => now()]);
        $this->assertFalse($m->fresh()->isOverdue());
    }

    public function test_overload_above_100_percent_is_detected_across_projects(): void
    {
        $tech = $this->staff('technicien');
        $p1 = $this->project();
        $p2 = $this->project();
        $p1->members()->create(['user_id' => $tech->id, 'allocation' => 60, 'from_date' => '2027-03-01', 'to_date' => '2027-03-31']);
        $this->assertCount(0, $this->svc->overloads($p1));

        $p2->members()->create(['user_id' => $tech->id, 'allocation' => 50, 'from_date' => '2027-03-20', 'to_date' => '2027-04-10']);
        $over = $this->svc->overloads($p1);
        $this->assertCount(1, $over);
        $this->assertSame(110, $over[0]['allocation']);
        $this->assertSame('2027-03-20', $over[0]['date']);
    }

    public function test_tool_cannot_be_booked_by_another_project_on_the_same_period(): void
    {
        $tool = Tool::query()->create(['code' => 'NAC-01', 'name' => 'Nacelle']);
        $p1 = $this->project();
        $p2 = $this->project();
        ProjectToolBooking::query()->create(['project_id' => $p1->id, 'tool_id' => $tool->id, 'from_date' => '2027-03-10', 'to_date' => '2027-03-15']);
        ProjectToolBooking::query()->create(['project_id' => $p2->id, 'tool_id' => $tool->id, 'from_date' => '2027-03-16', 'to_date' => '2027-03-18']);

        $this->expectException(ValidationException::class);
        ProjectToolBooking::query()->create(['project_id' => $p2->id, 'tool_id' => $tool->id, 'from_date' => '2027-03-14', 'to_date' => '2027-03-16']);
    }

    public function test_budget_is_frozen_on_validation_and_revisions_are_traced(): void
    {
        $fin = $this->staff('responsable_financier');
        $p = $this->project();
        $phase = $p->phases()->first();
        $line = $p->budgetLines()->create(['project_phase_id' => $phase->id, 'nature' => 'materiel', 'amount' => 3000]);
        $line->update(['amount' => 3200]); // avant validation : libre
        $this->assertEquals(3200, (float) $line->fresh()->initial_amount);

        $this->svc->freezeBudget($p, $fin);
        $p->refresh();
        $this->assertTrue($p->isBudgetFrozen());
        $this->assertSame('active', $p->status);

        try {
            $line->fresh()->update(['amount' => 5000]);
            $this->fail('Un budget validé ne se modifie pas directement.');
        } catch (ValidationException) {
        }

        $this->svc->reviseBudgetLine($line->fresh(), 3500, 'Hausse du prix des batteries', $fin);
        $line->refresh();
        $this->assertEquals(3200, (float) $line->initial_amount);
        $this->assertEquals(3500, (float) $line->amount);
        $this->assertSame(1, $line->revisions()->count());
        $this->assertTrue(AuditLog::query()->where('event', 'project.budget_revised')->exists());

        $p->expenses()->create(['project_phase_id' => $phase->id, 'nature' => 'materiel', 'label' => 'Batteries', 'amount' => 3800, 'spent_on' => '2027-03-05']);
        $v = $this->svc->varianceByPhase($p)->firstWhere('phase', $phase->name);
        $this->assertEquals(-300, $v['variance']);
    }

    public function test_approved_change_updates_budget_contract_and_planning_with_traceability(): void
    {
        $pm = $this->staff('chef_projet');
        $p = $this->project(['manager' => $pm, 'contract_amount' => 5000]);
        $phase = $p->phases()->first();
        $this->task($p, 'Pose', '2027-03-01', '2027-03-20');
        $this->svc->refreshEndDate($p);
        $p->budgetLines()->create(['project_phase_id' => $phase->id, 'nature' => 'materiel', 'amount' => 3000]);
        $this->svc->freezeBudget($p->fresh(), $pm);

        $cr = $p->changeRequests()->create(['reference' => $this->svc->nextChangeReference($p), 'title' => 'Deux panneaux de plus', 'project_phase_id' => $phase->id, 'nature' => 'materiel', 'cost_impact' => 300, 'price_impact' => 450, 'delay_days' => 2]);
        $this->assertSame('PRJ-2027-001-M01', $cr->reference);

        try {
            $this->svc->approveChange($cr, '', $pm);
            $this->fail('La validation client est obligatoire.');
        } catch (ValidationException) {
        }

        $this->svc->approveChange($cr->fresh(), 'M. Client', $pm);
        $p->refresh();
        $this->assertEquals(3300, (float) $p->budgetLines()->sum('amount'));
        $this->assertEquals(3000, (float) $p->budgetLines()->sum('initial_amount'));
        $this->assertEquals(5450, (float) $p->contract_amount);
        $this->assertSame('2027-03-22', $p->end_date->toDateString());
        $this->assertSame($cr->id, (int) ProjectBudgetLine::query()->first()->revisions()->first()->project_change_request_id);
        $this->assertSame('approved', $cr->fresh()->status);
    }

    public function test_progress_shows_physical_and_financial_advancement(): void
    {
        $p = $this->project();
        $this->task($p, 'A', '2027-03-01', '2027-03-02', ['planned_hours' => 30, 'progress' => 100, 'status' => 'done']);
        $this->task($p, 'B', '2027-03-03', '2027-03-04', ['planned_hours' => 10, 'progress' => 0]);
        $p->budgetLines()->create(['nature' => 'materiel', 'amount' => 1000]);
        $p->expenses()->create(['nature' => 'materiel', 'label' => 'x', 'amount' => 500, 'spent_on' => '2027-03-02']);

        $r = $this->svc->progress($p);
        $this->assertEquals(75.0, $r['physical']);
        $this->assertEquals(50.0, $r['financial']);
        $this->assertEquals(-25.0, $r['gap']);
    }

    public function test_acceptance_archives_signed_pv_and_final_acceptance_requires_lifted_reserves(): void
    {
        Storage::fake('local');
        $pm = $this->staff('chef_projet');
        $p = $this->project(['manager' => $pm]);
        $pv = app(DocumentService::class)->create(['title' => 'PV provisoire', 'category' => 'pv', 'client_id' => $p->client_id, 'documentable_type' => $p->getMorphClass(), 'documentable_id' => $p->id], UploadedFile::fake()->createWithContent('pv.pdf', "%PDF-1.4\n%%EOF"), $pm);

        $acc = $this->svc->recordAcceptance($p, 'provisional', ['document_id' => $pv->id, 'client_signatory' => 'M. Client'], ['Étiquetage du coffret', ''], $pm);
        $this->assertTrue($pv->fresh()->isLocked(), 'Le PV signé est verrouillé.');
        $this->assertSame(1, $acc->reserves()->count());

        try {
            $this->svc->recordAcceptance($p, 'final', [], [], $pm);
            $this->fail('Réception définitive impossible avec des réserves ouvertes.');
        } catch (ValidationException) {
        }

        $this->svc->liftReserve($acc->reserves()->first(), $pm);
        $this->svc->recordAcceptance($p, 'final', [], [], $pm);
        $this->assertSame('accepted', $p->fresh()->status);
    }

    public function test_closed_project_is_read_only_and_its_financial_figures_are_frozen(): void
    {
        $pm = $this->staff('chef_projet');
        $p = $this->project(['manager' => $pm, 'contract_amount' => 5000]);
        $p->budgetLines()->create(['nature' => 'materiel', 'amount' => 3000]);
        $p->expenses()->create(['nature' => 'materiel', 'label' => 'x', 'amount' => 3100, 'spent_on' => '2027-03-02']);

        try {
            $this->svc->close($p, 'Bilan', '', $pm);
            $this->fail('La clôture exige la réception définitive.');
        } catch (ValidationException) {
        }

        $this->svc->recordAcceptance($p, 'final', [], [], $pm);
        $this->svc->close($p->fresh(), 'Installation livrée', 'Commander les batteries plus tôt', $pm);
        $p->refresh();
        $this->assertTrue($p->isClosed());
        $this->assertEquals(1900, $p->final_figures['margin']);

        foreach ([
            fn () => $p->update(['title' => 'Autre']),
            fn () => $p->expenses()->create(['nature' => 'materiel', 'label' => 'y', 'amount' => 10, 'spent_on' => '2027-03-03']),
            fn () => $p->tasks()->create(['name' => 'T', 'project_phase_id' => $p->phases()->first()->id, 'start_date' => '2027-03-01', 'end_date' => '2027-03-01']),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Un projet clos est en lecture seule.');
            } catch (ValidationException) {
            }
        }
    }

    public function test_project_documents_inherit_project_access(): void
    {
        Storage::fake('local');
        $p = $this->project();
        $member = $this->staff('technicien');
        $outsider = $this->staff('technicien');
        $p->members()->create(['user_id' => $member->id, 'allocation' => 50, 'from_date' => '2027-03-01', 'to_date' => '2027-03-31']);
        $make = fn ($cat) => app(DocumentService::class)->create(['title' => 'Doc '.$cat, 'category' => $cat, 'client_id' => $p->client_id, 'documentable_type' => $p->getMorphClass(), 'documentable_id' => $p->id], UploadedFile::fake()->createWithContent('f.pdf', "%PDF-1.4\n%%EOF"));
        $plan = $make('plan_electrique');
        $report = $make('rapport');
        $contract = $make('contrat');

        $this->assertTrue(DocumentAccess::canView($member, $plan));
        $this->assertTrue(DocumentAccess::canView($member, $report));
        $this->assertFalse(DocumentAccess::canView($member, $contract), 'Les contrats restent soumis à leur permission.');
        $this->assertFalse(DocumentAccess::canView($outsider, $plan));
    }

    public function test_periodic_report_is_produced_on_its_due_date(): void
    {
        Storage::fake('local');
        $p = $this->project();
        $p->update(['status' => 'active', 'next_report_on' => '2027-03-08']);
        $this->task($p, 'Étude', '2027-03-01', '2027-03-05', ['status' => 'done']);

        $this->assertSame(1, app(ProjectAutomation::class)->generateDueReports());
        $report = $p->reports()->first();
        $this->assertTrue($report->automatic);
        $this->assertSame('2027-03-07', $report->period_end->toDateString());
        Storage::disk('local')->assertExists($report->path);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($report->path));
        $this->assertSame('2027-03-15', $p->fresh()->next_report_on->toDateString());
        $this->assertSame(0, app(ProjectAutomation::class)->generateDueReports());
    }

    public function test_project_list_is_limited_to_own_projects_without_view_all(): void
    {
        $tech = $this->staff('technicien');
        $mine = $this->project();
        $other = $this->project();
        $mine->members()->create(['user_id' => $tech->id, 'allocation' => 20, 'from_date' => '2027-03-01', 'to_date' => '2027-03-31']);

        $this->assertSame([$mine->id], Project::query()->visibleTo($tech)->pluck('id')->all());
        $this->assertCount(2, Project::query()->visibleTo($this->staff('responsable_financier'))->get());
    }
}
