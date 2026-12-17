<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\AvailabilityReport;
use App\Filament\Resources\EquipmentResource\Pages\CreateEquipment;
use App\Filament\Resources\EquipmentResource\Pages\ListEquipments;
use App\Filament\Resources\EquipmentResource\Pages\ViewEquipment;
use App\Models\ClientSite;
use App\Models\Equipment;
use App\Models\EquipmentFailure;
use App\Models\MaintenanceContract;
use App\Models\MaintenancePlan;
use App\Models\Ticket;
use App\Services\MaintenanceService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Écrans GMAO (M11) : registre, fiches, contrats, plans, calendrier, rapport, étiquettes QR, droits. */
class MaintenanceScreensTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    public function test_maintenance_screens_render_and_act(): void
    {
        $this->seedRoles();
        Notification::fake();
        $rt = $this->staff('responsable_technique');
        $client = $this->client(['name' => 'Hôpital Kalamu']);
        $site = ClientSite::query()->create(['client_id' => $client->id, 'name' => 'Bloc A', 'address' => 'Avenue Test']);
        $contract = MaintenanceContract::query()->create(['reference' => 'CTR-2026-0001', 'client_id' => $client->id, 'title' => 'Maintenance solaire', 'response_hours' => 6, 'starts_on' => today()->subMonth()]);
        $plan = MaintenancePlan::query()->create(['equipment_type' => 'onduleur', 'name' => 'Contrôle trimestriel', 'interval_days' => 90, 'lead_days' => 7]);
        $eq = app(MaintenanceService::class)->register(['client_id' => $client->id, 'client_site_id' => $site->id, 'maintenance_contract_id' => $contract->id, 'type' => 'onduleur', 'name' => 'Onduleur bloc A', 'installed_on' => today()->subYear()->toDateString()]);
        EquipmentFailure::query()->create(['equipment_id' => $eq->id, 'failed_at' => now()->subDays(10), 'restored_at' => now()->subDays(10)->addHours(6)]);

        $this->actingAs($rt);
        foreach (['/admin/equipment', '/admin/equipment/create', "/admin/equipment/{$eq->id}", "/admin/equipment/{$eq->id}/edit",
            '/admin/maintenance-contracts', '/admin/maintenance-contracts/create', "/admin/maintenance-contracts/{$contract->id}/edit",
            '/admin/maintenance-plans', '/admin/maintenance-plans/create', "/admin/maintenance-plans/{$plan->id}/edit",
            '/admin/maintenance/calendrier', '/admin/maintenance/disponibilite'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/admin/equipment/{$eq->id}")->assertSee($eq->code)->assertSee('<svg', false);
        $this->get('/admin/maintenance/calendrier')->assertSee('Onduleur bloc A');

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Création via le service (code et jeton QR attribués).
        Livewire::test(CreateEquipment::class)
            ->fillForm(['client_id' => $client->id, 'client_site_id' => $site->id, 'type' => 'serveur', 'name' => 'Serveur fichiers', 'status' => 'in_service'])
            ->call('create')->assertHasNoFormErrors();
        $this->assertNotNull(Equipment::query()->where('name', 'Serveur fichiers')->value('qr_token'));

        // Panne signalée depuis la fiche : ordre de travail correctif.
        Livewire::test(ViewEquipment::class, ['record' => $eq->id])
            ->callAction('failure', ['priority' => 'urgent', 'description' => 'Plus de sortie 230 V.'])
            ->assertNotified('Ordre de travail créé.');
        $this->assertSame('down', $eq->fresh()->status);
        $this->assertSame(1, Ticket::query()->where('equipment_id', $eq->id)->where('type', 'corrective')->count());

        // Étiquettes QR en PDF.
        $pdf = Livewire::test(ViewEquipment::class, ['record' => $eq->id])->callAction('label')->assertFileDownloaded('ELECINFO_etiquettes_QR.pdf');
        $this->assertStringStartsWith('%PDF', base64_decode($pdf->effects['download']['content']));
        Livewire::test(ListEquipments::class)->callTableBulkAction('labels', [$eq->id])->assertFileDownloaded('ELECINFO_etiquettes_QR.pdf');

        // Rapport de disponibilité exportable.
        Livewire::test(AvailabilityReport::class)->set('client', $client->id)->assertSee('Onduleur bloc A')
            ->call('export')->assertFileDownloaded();

        // Droits : un commercial ne voit pas la GMAO, un technicien lit sans modifier.
        $this->actingAs($this->staff('commercial'))->get('/admin/equipment')->assertForbidden();
        $this->actingAs($this->staff('technicien'));
        $this->get("/admin/equipment/{$eq->id}")->assertOk();
        $this->get('/admin/equipment/create')->assertForbidden();
    }
}
