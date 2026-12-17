<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\StaffPlanning;
use App\Filament\Pages\WorkHours;
use App\Filament\Resources\EmployeeResource\Pages\CreateEmployee;
use App\Filament\Resources\EmployeeResource\Pages\ViewEmployee;
use App\Filament\Resources\EmployeeResource\RelationManagers\CredentialsRelationManager;
use App\Filament\Resources\EmployeeResource\RelationManagers\WorkLogsRelationManager;
use App\Filament\Resources\LeaveRequestResource\Pages\CreateLeaveRequest;
use App\Filament\Resources\LeaveRequestResource\Pages\ListLeaveRequests;
use App\Filament\Resources\TicketResource\Pages\ViewTicket;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Skill;
use App\Models\Team;
use App\Models\User;
use App\Services\TicketService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Écrans RH (M14) : dossiers, congés, équipes, planning, relevé d'heures, affectation, droits. */
class HrScreensTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    public function test_hr_screens_render_and_act(): void
    {
        $this->seedRoles();
        Notification::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $rh = $this->staff('responsable_rh');
        $tech = $this->staff('technicien', ['name' => 'Technicien Démo']);
        Skill::query()->create(['name' => 'Câblage tableau', 'category' => 'Électricité']);

        $this->as($rh);
        Livewire::test(CreateEmployee::class)->fillForm([
            'name' => 'Technicien Démo', 'job_title' => 'Électricien', 'department' => 'Technique', 'contract_type' => 'cdi', 'user_id' => $tech->id, 'specialties' => ['electricite'],
        ])->call('create')->assertHasNoFormErrors();
        $emp = Employee::query()->sole();
        $this->assertStringStartsWith('EMP-', $emp->number);
        $emp->credentials()->create(['kind' => 'habilitation', 'name' => 'B1V', 'expires_on' => now()->addYear()]);
        $team = Team::query()->create(['name' => 'Équipe A']);
        $team->employees()->attach($emp->id);

        foreach (['/admin/employees', '/admin/employees/create', "/admin/employees/{$emp->id}", "/admin/employees/{$emp->id}/edit", '/admin/skills', '/admin/skills/create',
            '/admin/teams', '/admin/teams/create', "/admin/teams/{$team->id}/edit", '/admin/leave-requests', '/admin/leave-requests/create', '/admin/rh/planning', '/admin/rh/heures'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/admin/employees/{$emp->id}")->assertSee('Électricien')->assertSee('Électricité');
        Livewire::test(WorkHours::class)->call('export')->assertFileDownloaded();
        foreach (['Credentials', 'Skills', 'Trainings', 'Leaves', 'WorkLogs'] as $rm) {
            Livewire::test('App\\Filament\\Resources\\EmployeeResource\\RelationManagers\\'.$rm.'RelationManager', ['ownerRecord' => $emp, 'pageClass' => ViewEmployee::class])->assertOk();
        }
        Livewire::test(CredentialsRelationManager::class, ['ownerRecord' => $emp, 'pageClass' => ViewEmployee::class])->assertSee('B1V');
        Livewire::test(WorkLogsRelationManager::class, ['ownerRecord' => $emp, 'pageClass' => ViewEmployee::class])
            ->callTableAction('create', data: ['worked_on' => now()->toDateString(), 'hours' => 3, 'activity' => 'atelier'])->assertHasNoTableActionErrors();
        $this->assertSame(3.0, (float) $emp->workLogs()->sum('hours'));

        // Le technicien demande son congé ; il ne voit pas les dossiers.
        $this->as($tech);
        $this->get('/admin/employees')->assertForbidden();
        $this->get('/admin/rh/heures')->assertForbidden();
        Livewire::test(CreateLeaveRequest::class)->fillForm(['employee_id' => $emp->id, 'type' => 'annual', 'starts_on' => now()->addDays(10)->toDateString(), 'ends_on' => now()->addDays(12)->toDateString()])
            ->call('create')->assertHasNoFormErrors();
        $leave = LeaveRequest::query()->sole();
        Livewire::test(ListLeaveRequests::class)->assertCanSeeTableRecords([$leave])->assertTableActionHidden('approve', $leave);

        // Les RH valident ; le planning affiche l'absence.
        $this->as($rh);
        Livewire::test(ListLeaveRequests::class)->callTableAction('approve', $leave)->assertNotified('Congé validé.');
        $this->assertSame('approved', $leave->fresh()->status);
        Livewire::test(StaffPlanning::class)->set('start', now()->addDays(10)->toDateString())->assertSee('Congé annuel');

        // Affectation d'une intervention : congés et habilitations contrôlés, équipe affectable.
        $planner = $this->staff('responsable_technique');
        $this->as($planner);
        $ticket = app(TicketService::class)->create(['client_id' => $this->client()->id, 'domain' => 'electricite', 'type' => 'depannage', 'priority' => 'normal', 'title' => 'Panne', 'description' => 'Test']);
        $ticket->update(['scheduled_at' => now()->addDays(11), 'required_clearance' => 'B1V']);
        Livewire::test(ViewTicket::class, ['record' => $ticket->id])->callAction('assign', ['technicians' => [$tech->id]])->assertNotified();
        $this->assertSame(0, $ticket->technicians()->count()); // en congé ce jour-là
        $ticket->update(['scheduled_at' => now()->addDays(20)]);
        Livewire::test(ViewTicket::class, ['record' => $ticket->id])->callAction('assignTeam', ['team_id' => $team->id])->assertNotified('Équipe affectée.');
        $this->assertSame([$tech->id], $ticket->technicians()->pluck('users.id')->all());
        $this->get("/admin/tickets/{$ticket->id}/edit")->assertOk()->assertSee('Habilitation exigée');
        $this->get('/admin/rh/planning')->assertOk();
        $this->get('/admin/employees')->assertForbidden(); // dossiers réservés aux RH et à la direction
        $this->as($this->staff('directeur_general'))->get("/admin/employees/{$emp->id}")->assertOk();
    }
}
