<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages\CreateProject;
use App\Filament\Resources\ProjectResource\Pages\ProjectGantt;
use App\Filament\Resources\ProjectResource\Pages\ProjectKanban;
use App\Filament\Resources\ProjectResource\Pages\ViewProject;
use App\Models\Project;
use App\Models\Tool;
use App\Services\ProjectService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Écrans de la gestion des projets (M05) : fiche, onglets, Gantt, Kanban, droits. */
class ProjectScreensTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    public function test_project_screens_render_and_gantt_kanban_act(): void
    {
        $this->seedRoles();
        $pm = $this->staff('chef_projet');
        $svc = app(ProjectService::class);
        $p = $svc->create(['type' => 'electrique', 'title' => 'Rénovation TGBT', 'client_id' => $this->client()->id, 'manager_id' => $pm->id, 'start_date' => '2027-03-01'], $pm);
        $phase = $p->phases()->first();
        $a = $p->tasks()->create(['name' => 'Étude', 'project_phase_id' => $phase->id, 'start_date' => '2027-03-01', 'end_date' => '2027-03-03']);
        $b = $p->tasks()->create(['name' => 'Pose', 'project_phase_id' => $phase->id, 'start_date' => '2027-03-04', 'end_date' => '2027-03-05']);
        $svc->addDependency($b, $a);
        $p->milestones()->create(['name' => 'Fin des travaux', 'due_date' => '2027-03-06']);
        $p->risks()->create(['title' => 'Retard de livraison', 'probability' => 4, 'impact' => 4]);
        $p->budgetLines()->create(['project_phase_id' => $phase->id, 'nature' => 'materiel', 'amount' => 1000]);
        $tool = Tool::query()->create(['code' => 'MEG-1', 'name' => 'Mégohmmètre']);

        $this->actingAs($pm);
        foreach (['/admin/projects', '/admin/projects/create', "/admin/projects/{$p->id}", "/admin/projects/{$p->id}/edit", "/admin/projects/{$p->id}/gantt", "/admin/projects/{$p->id}/kanban", '/admin/tools', "/admin/tools/{$tool->id}/edit"] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/admin/projects/{$p->id}")->assertSee('Retard de livraison')->assertSee('Rénovation TGBT');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        foreach ((new \ReflectionClass(ProjectResource::class))->getMethod('getRelations')->invoke(null) as $rm) {
            Livewire::test($rm, ['ownerRecord' => $p, 'pageClass' => ViewProject::class])->assertOk();
        }

        Livewire::test(CreateProject::class)
            ->fillForm(['type' => 'informatique', 'title' => 'Réseau du siège', 'client_id' => $p->client_id, 'currency' => 'USD', 'report_frequency' => 'monthly'])
            ->call('create')->assertHasNoFormErrors();
        $created = Project::query()->where('title', 'Réseau du siège')->firstOrFail();
        $this->assertSame(5, $created->phases()->count());

        Livewire::test(ProjectKanban::class, ['record' => $p->id])->call('setStatus', $b->id, 'in_progress')->assertNotified();
        $this->assertSame('in_progress', $b->fresh()->status);

        Livewire::test(ProjectGantt::class, ['record' => $p->id])->call('moveTask', $a->id, '2027-03-08');
        $this->assertSame('2027-03-11', $b->fresh()->start_date->toDateString());

        $outsider = $this->staff('technicien');
        $this->actingAs($outsider);
        $this->get('/admin/projects')->assertOk()->assertDontSee('Rénovation TGBT');
        $this->get("/admin/projects/{$p->id}")->assertNotFound();
        $this->actingAs($this->staff('commercial'));
        $this->get('/admin/projects')->assertForbidden();
    }
}
