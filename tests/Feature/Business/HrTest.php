<?php

namespace Tests\Feature\Business;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketTimeEntry;
use App\Models\User;
use App\Models\WorkLog;
use App\Notifications\StaffAlert;
use App\Services\HrService;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

class HrTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    private HrService $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Notification::fake();
        $this->hr = app(HrService::class);
        Carbon::setTestNow('2027-03-01 08:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function tech(string $name = 'Technicien', array $attrs = []): User
    {
        $u = $this->staff('technicien', ['name' => $name]);
        Employee::query()->create(['name' => $name, 'user_id' => $u->id, ...$attrs]);

        return $u;
    }

    private function ticket(array $attrs = []): Ticket
    {
        $t = app(TicketService::class)->create([
            'client_id' => $this->client()->id, 'domain' => 'electricite', 'type' => 'depannage', 'priority' => 'normal',
            'title' => 'Panne', 'description' => 'Plus de courant.',
        ]);
        $t->update($attrs);

        return $t->fresh();
    }

    private function approvedLeave(User $u, string $from, string $to): LeaveRequest
    {
        $l = $this->hr->requestLeave($u->employee, ['type' => 'annual', 'starts_on' => $from, 'ends_on' => $to], $u);
        $this->hr->decideLeave($l, true, $this->staff('responsable_rh'));

        return $l->fresh();
    }

    public function test_approved_leave_blocks_assignment_on_its_period(): void
    {
        $u = $this->tech('Jean');
        $this->approvedLeave($u, '2027-03-10', '2027-03-14');
        $planner = $this->staff('responsable_technique');
        $svc = app(TicketService::class);

        $during = $this->ticket(['scheduled_at' => Carbon::parse('2027-03-12 09:00', config('elecinfo.timezone'))->utc()]);
        try {
            $svc->assign($during, [$u->id], $planner);
            $this->fail('Affectation pendant un congé validé.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Jean est en congé du 10/03/2027 au 14/03/2027', $e->errors()['technicians'][0]);
        }
        $after = $this->ticket(['scheduled_at' => Carbon::parse('2027-03-15 09:00', config('elecinfo.timezone'))->utc()]);
        $svc->assign($after, [$u->id], $planner);
        $this->assertTrue($after->technicians()->where('users.id', $u->id)->exists());

        // Replanifier sur la période de congé est refusé aussi.
        $after->update(['scheduled_at' => Carbon::parse('2027-03-11 09:00', config('elecinfo.timezone'))->utc()]);
        $this->expectException(ValidationException::class);
        $svc->transition($after->fresh(), 'planned', $planner);
    }

    public function test_a_requested_or_rejected_leave_does_not_block(): void
    {
        $u = $this->tech();
        $l = $this->hr->requestLeave($u->employee, ['type' => 'annual', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-12'], $u);
        $t = $this->ticket(['scheduled_at' => Carbon::parse('2027-03-11 09:00', config('elecinfo.timezone'))->utc()]);
        app(TicketService::class)->assign($t, [$u->id], $this->staff('responsable_technique'));
        $this->hr->decideLeave($l, false, $this->staff('responsable_rh'), 'Pic d\'activité');
        $this->assertSame('rejected', $l->fresh()->status);
    }

    public function test_expired_clearance_prevents_assignment_to_a_mission_that_requires_it(): void
    {
        $valid = $this->tech('Valide');
        $valid->employee->credentials()->create(['kind' => 'habilitation', 'name' => 'B2V', 'expires_on' => '2028-01-01']);
        $expired = $this->tech('Expirée');
        $expired->employee->credentials()->create(['kind' => 'habilitation', 'name' => 'BR', 'expires_on' => '2027-02-01']);
        $none = $this->tech('Sans');
        $t = $this->ticket(['required_clearance' => 'B1V', 'scheduled_at' => Carbon::parse('2027-03-05 09:00', config('elecinfo.timezone'))->utc()]);
        $svc = app(TicketService::class);
        $planner = $this->staff('responsable_technique');

        $svc->assign($t, [$valid->id], $planner); // B2V couvre B1V
        foreach ([$expired, $none] as $u) {
            try {
                $svc->assign($t, [$u->id], $planner);
                $this->fail('Affectation sans habilitation valide.');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('n\'a pas d\'habilitation B1V valide', $e->errors()['technicians'][0]);
            }
        }
        $this->assertTrue($this->hr->satisfies('H2V', 'H1'));
        $this->assertFalse($this->hr->satisfies('BR', 'B2'));
        $this->assertFalse($this->hr->satisfies('B2V', 'H0'));

        // Une habilitation qui expire avant la date de la mission ne suffit pas.
        $valid->employee->credentials()->update(['expires_on' => '2027-03-04']);
        $this->expectException(ValidationException::class);
        $svc->assign($t, [$valid->id], $planner);
    }

    public function test_specialists_are_proposed_first_with_availability_notes(): void
    {
        $a = $this->tech('Alice', ['specialties' => ['solaire']]);
        $b = $this->tech('Bruno', ['specialties' => ['electricite']]);
        $this->approvedLeave($b, '2027-03-05', '2027-03-06');
        $t = $this->ticket(['scheduled_at' => Carbon::parse('2027-03-05 10:00', config('elecinfo.timezone'))->utc()]);

        $opts = $this->hr->technicianOptions($t, [$a->id => 'Alice', $b->id => 'Bruno']);

        $this->assertSame([$b->id, $a->id], array_keys($opts));
        $this->assertSame('Bruno (spécialiste, en congé)', $opts[$b->id]);
        $this->assertSame('Alice', $opts[$a->id]);
    }

    public function test_certifications_alert_60_days_before_expiry_once(): void
    {
        $rh = $this->staff('responsable_rh');
        $u = $this->tech('Claire');
        $soon = $u->employee->credentials()->create(['kind' => 'certification', 'name' => 'Installateur photovoltaïque', 'expires_on' => '2027-04-29']); // J+59
        $u->employee->credentials()->create(['kind' => 'habilitation', 'name' => 'B1V', 'expires_on' => '2027-05-02']); // J+62

        $this->assertSame(1, $this->hr->alertExpiring());
        $this->assertSame(0, $this->hr->alertExpiring());
        Notification::assertSentTo($rh, StaffAlert::class, fn ($n) => str_contains($n->title, 'Installateur photovoltaïque') && str_contains($n->body, 'Claire'));
        Notification::assertSentTo($u, StaffAlert::class);

        $soon->update(['expires_on' => '2027-04-30']); // renouvellement mal saisi : nouvelle alerte
        $this->assertSame(1, $this->hr->alertExpiring());
    }

    public function test_leave_rules_overlap_self_approval_and_conflicts(): void
    {
        $u = $this->tech('Denis');
        $rh = $this->staff('responsable_rh');
        Employee::query()->create(['name' => 'RH', 'user_id' => $rh->id]);
        $t = $this->ticket(['scheduled_at' => Carbon::parse('2027-03-20 09:00', config('elecinfo.timezone'))->utc()]);
        app(TicketService::class)->assign($t, [$u->id], $this->staff('responsable_technique'));

        $l = $this->hr->requestLeave($u->employee, ['type' => 'annual', 'starts_on' => '2027-03-18', 'ends_on' => '2027-03-22'], $u);
        try {
            $this->hr->requestLeave($u->employee, ['type' => 'sick', 'starts_on' => '2027-03-22', 'ends_on' => '2027-03-23'], $u);
            $this->fail('Chevauchement accepté.');
        } catch (ValidationException) {
        }
        try {
            $this->hr->decideLeave($l, true, $u); // le technicien n'a pas le droit
            $this->fail('Validation sans droit.');
        } catch (ValidationException) {
        }
        $own = $this->hr->requestLeave($rh->employee, ['type' => 'annual', 'starts_on' => '2027-04-01', 'ends_on' => '2027-04-02'], $rh);
        try {
            $this->hr->decideLeave($own, true, $rh); // jamais sa propre demande
            $this->fail('Auto-validation acceptée.');
        } catch (ValidationException) {
        }

        $conflicts = $this->hr->decideLeave($l, true, $rh);
        $this->assertSame([$t->id], $conflicts->pluck('id')->all()); // intervention déjà planifiée à réaffecter
        $this->assertSame(5, $l->fresh()->days());
    }

    public function test_team_assignment_to_ticket_and_project(): void
    {
        $a = $this->tech('Alice');
        $b = $this->tech('Bruno');
        $team = Team::query()->create(['name' => 'Équipe solaire']);
        $team->employees()->attach([$a->employee->id, $b->employee->id]);
        $t = $this->ticket();
        $planner = $this->staff('chef_projet');

        $this->hr->assignTeamToTicket($t, $team, $planner);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $t->technicians()->pluck('users.id')->all());
        $this->assertSame($team->id, $t->fresh()->team_id);

        $project = Project::query()->create(['code' => 'PRJ-1', 'type' => 'photovoltaique', 'title' => 'Centrale', 'client_id' => $this->client()->id]);
        $this->assertSame(2, $this->hr->assignTeamToProject($project, $team, '2027-03-01', '2027-03-31', $planner));
        $this->assertSame(0, $this->hr->assignTeamToProject($project, $team, '2027-03-15', '2027-03-20', $planner)); // déjà membres
        $this->assertSame($team->id, $project->fresh()->team_id);
    }

    public function test_planning_and_hours_by_period(): void
    {
        $u = $this->tech('Emma');
        $e = $u->employee;
        $this->approvedLeave($u, '2027-03-02', '2027-03-03');
        $e->trainings()->create(['title' => 'Habilitation BR', 'starts_on' => '2027-03-04', 'ends_on' => '2027-03-04']);
        $t = $this->ticket(['scheduled_at' => Carbon::parse('2027-03-05 09:30', config('elecinfo.timezone'))->utc()]);
        app(TicketService::class)->assign($t, [$u->id], $this->staff('responsable_technique'));
        TicketTimeEntry::query()->create(['ticket_id' => $t->id, 'user_id' => $u->id, 'started_at' => Carbon::parse('2027-03-05 09:30', config('elecinfo.timezone'))->utc(), 'ended_at' => Carbon::parse('2027-03-05 12:00', config('elecinfo.timezone'))->utc(), 'minutes' => 150]);
        WorkLog::query()->create(['employee_id' => $e->id, 'worked_on' => '2027-03-04', 'hours' => 4, 'activity' => 'formation']);
        WorkLog::query()->create(['employee_id' => $e->id, 'worked_on' => '2027-04-04', 'hours' => 8, 'activity' => 'bureau']); // hors période

        $row = collect($this->hr->planning(Carbon::parse('2027-03-01'), Carbon::parse('2027-03-07')))->firstWhere(fn ($r) => $r['employee']->id === $e->id);
        $this->assertSame('leave', $row['days']['2027-03-02'][0]['type']);
        $this->assertSame('training', $row['days']['2027-03-04'][0]['type']);
        $this->assertStringStartsWith('09:30 '.$t->reference, $row['days']['2027-03-05'][0]['label']);
        $this->assertSame([], $row['days']['2027-03-01']);

        $h = collect($this->hr->hours(Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31')))->firstWhere(fn ($r) => $r['employee']->id === $e->id);
        $this->assertSame(2.5, $h['tickets']);
        $this->assertSame(4.0, $h['logs']);
        $this->assertSame(6.5, $h['total']);
        $this->assertSame(['formation' => 4.0], $h['by_activity']);
    }
}
