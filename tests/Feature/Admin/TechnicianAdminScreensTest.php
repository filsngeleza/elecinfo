<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\TicketResource\Pages\ViewTicket;
use App\Filament\Resources\TicketResource\RelationManagers\IncidentsRelationManager;
use App\Filament\Resources\TicketResource\RelationManagers\TimeEntriesRelationManager;
use App\Filament\Resources\TicketResource\RelationManagers\UsedMaterialsRelationManager;
use App\Services\TechnicianService;
use App\Services\TicketService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Suivi au back-office des saisies du portail technicien (M13). */
class TechnicianAdminScreensTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    public function test_ticket_tabs_incidents_and_material_validation(): void
    {
        Notification::fake();
        $this->seedRoles();
        $boss = $this->staff('responsable_technique');
        $tech = $this->staff('technicien');
        $ticket = app(TicketService::class)->create(['client_id' => $this->client()->id, 'domain' => 'electricite', 'title' => 'Panne', 'description' => 'x'], $boss);
        $ticket->technicians()->attach($tech->id);
        $svc = app(TechnicianService::class);
        $svc->clockIn($tech, $ticket, now()->subHour());
        $svc->clockOut($tech, $ticket, now());
        $m = $svc->declareMaterial($tech, $ticket, ['description' => 'Câble 2,5 mm²', 'quantity' => 10, 'unit' => 'm']);
        $incident = $svc->reportIncident($tech, $ticket, 'equipment', 'low', 'Échelle abîmée');

        $this->actingAs($boss);
        foreach (["/admin/tickets/{$ticket->id}", '/admin/incidents', "/admin/incidents/{$incident->id}", "/admin/incidents/{$incident->id}/edit"] as $url) {
            $this->get($url)->assertOk();
        }
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        foreach ([TimeEntriesRelationManager::class, IncidentsRelationManager::class] as $rm) {
            Livewire::test($rm, ['ownerRecord' => $ticket, 'pageClass' => ViewTicket::class])->assertOk();
        }
        Livewire::test(UsedMaterialsRelationManager::class, ['ownerRecord' => $ticket, 'pageClass' => ViewTicket::class])
            ->callTableAction('validate', $m)->assertNotified();
        $this->assertSame('validated', $m->fresh()->status);
    }
}
