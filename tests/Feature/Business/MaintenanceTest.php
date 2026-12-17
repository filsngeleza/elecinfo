<?php

namespace Tests\Feature\Business;

use App\Models\Client;
use App\Models\ClientSite;
use App\Models\Equipment;
use App\Models\EquipmentFailure;
use App\Models\EquipmentPlanState;
use App\Models\MaintenanceContract;
use App\Models\MaintenancePlan;
use App\Models\Ticket;
use App\Notifications\MaintenanceDue;
use App\Notifications\StaffAlert;
use App\Services\MaintenanceService;
use App\Services\ReliabilityMetrics;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

class MaintenanceTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    private Client $customer;

    private ClientSite $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Notification::fake();
        $this->customer = $this->client(['email' => 'gmao@example.test']);
        $this->site = ClientSite::query()->create(['client_id' => $this->customer->id, 'name' => 'Siège', 'address' => '1, avenue Test', 'commune' => 'Gombe']);
    }

    private function contract(int $responseHours = 4): MaintenanceContract
    {
        return MaintenanceContract::query()->create([
            'reference' => 'CTR-TEST-'.uniqid(), 'client_id' => $this->customer->id, 'title' => 'Contrat de test',
            'response_hours' => $responseHours, 'starts_on' => today()->subMonth(), 'ends_on' => today()->addYear(), 'status' => 'active',
        ]);
    }

    private function equipment(array $attrs = []): Equipment
    {
        return app(MaintenanceService::class)->register([
            'client_id' => $this->customer->id, 'client_site_id' => $this->site->id, 'type' => 'onduleur', 'name' => 'Onduleur 5 kVA', ...$attrs,
        ]);
    }

    public function test_registration_gives_a_code_and_a_secret_qr_token_and_checks_the_site(): void
    {
        $eq = $this->equipment();
        $this->assertMatchesRegularExpression('/^EQP-\d{4}-0001$/', $eq->code);
        $this->assertSame(32, strlen($eq->qr_token));
        $this->assertStringEndsWith('/'.$eq->qr_token, $eq->scanUrl());

        $other = $this->client();
        $otherSite = ClientSite::query()->create(['client_id' => $other->id, 'name' => 'Ailleurs']);
        $this->expectException(ValidationException::class);
        $this->equipment(['client_site_id' => $otherSite->id]);
    }

    public function test_contract_of_another_client_is_refused(): void
    {
        $other = $this->client();
        $c = MaintenanceContract::query()->create(['reference' => 'CTR-X', 'client_id' => $other->id, 'title' => 'X', 'response_hours' => 4, 'starts_on' => today()]);
        $this->expectException(ValidationException::class);
        $this->equipment(['maintenance_contract_id' => $c->id]);
    }

    public function test_preventive_work_order_is_generated_once_and_notifies_client_and_manager(): void
    {
        $manager = $this->staff('responsable_technique');
        $plan = MaintenancePlan::query()->create(['equipment_type' => 'onduleur', 'name' => 'Contrôle trimestriel', 'interval_days' => 90, 'lead_days' => 7, 'duration_minutes' => 60]);
        $eq = $this->equipment(['installed_on' => today()->subDays(85)]);
        $state = EquipmentPlanState::query()->where('equipment_id', $eq->id)->firstOrFail();
        $this->assertTrue($state->next_due_on->isSameDay(today()->addDays(5)));

        $svc = app(MaintenanceService::class);
        $this->assertSame(1, $svc->generatePreventive());
        $this->assertSame(0, $svc->generatePreventive(), 'Un ordre de travail déjà ouvert ne doit pas être dupliqué.');

        $ticket = Ticket::query()->where('maintenance_plan_id', $plan->id)->firstOrFail();
        $this->assertSame('preventive', $ticket->type);
        $this->assertSame('solaire', $ticket->domain);
        $this->assertSame($eq->id, $ticket->equipment_id);
        Notification::assertSentTo(new AnonymousNotifiable, MaintenanceDue::class, fn ($n, $ch, $notifiable) => $notifiable->routes['mail'] === 'gmao@example.test');
        Notification::assertSentTo($manager, StaffAlert::class);

        // Réalisation : l'échéance suivante part de la date de réalisation.
        $ticket->scheduled_at = now()->addDay();
        app(TicketService::class)->transition($ticket, 'planned');
        app(TicketService::class)->transition($ticket, 'in_progress');
        app(TicketService::class)->transition($ticket, 'resolved', null, 'Contrôle effectué.');
        $state->refresh();
        $this->assertTrue($state->last_done_on->isSameDay(today()));
        $this->assertTrue($state->next_due_on->isSameDay(today()->addDays(90)));
    }

    public function test_overdue_plan_is_alerted_once(): void
    {
        $manager = $this->staff('responsable_technique');
        MaintenancePlan::query()->create(['equipment_type' => 'onduleur', 'name' => 'Annuel', 'interval_days' => 365, 'lead_days' => 7]);
        $eq = $this->equipment();
        EquipmentPlanState::query()->where('equipment_id', $eq->id)->update(['next_due_on' => today()->subDays(3)]);

        $svc = app(MaintenanceService::class);
        $this->assertSame(1, $svc->alertOverdue());
        $this->assertSame(0, $svc->alertOverdue());
        Notification::assertSentTo($manager, StaffAlert::class, fn (StaffAlert $n) => str_contains($n->title, 'en retard'));
    }

    public function test_failure_creates_corrective_ticket_with_contract_sla_and_resolution_restores_service(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 08:00:00'));
        $contract = $this->contract(4);
        $eq = $this->equipment(['maintenance_contract_id' => $contract->id]);

        $ticket = app(MaintenanceService::class)->reportFailure($eq, 'Alarme surcharge, plus de sortie.', 'high', null, 'electrique');
        $this->assertSame('corrective', $ticket->type);
        $this->assertSame($contract->id, $ticket->fresh()->maintenance_contract_id);
        $this->assertTrue($ticket->fresh()->sla_response_due_at->equalTo(now()->addHours(4)));
        $this->assertSame('down', $eq->fresh()->status);

        // Arrivée 5 h après le signalement : SLA dépassé.
        $this->travel(5)->hours();
        app(TicketService::class)->transition($ticket, 'in_progress');
        $ticket->refresh();
        $this->assertTrue($ticket->sla_breached);
        $this->assertSame(300, (int) $ticket->responseMinutes());

        $this->travel(3)->hours();
        app(TicketService::class)->transition($ticket, 'resolved', null, 'Carte de puissance remplacée.');
        $this->assertSame('in_service', $eq->fresh()->status);
        $failure = EquipmentFailure::query()->where('ticket_id', $ticket->id)->firstOrFail();
        $this->assertTrue($failure->restored_at->equalTo(now()));
    }

    public function test_arrival_within_sla_is_respected_and_unattended_breach_is_marked_by_automation(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 08:00:00'));
        $eq = $this->equipment(['maintenance_contract_id' => $this->contract(4)->id]);
        $ok = app(MaintenanceService::class)->reportFailure($eq, 'Panne A', 'normal');
        $late = app(MaintenanceService::class)->reportFailure($eq, 'Panne B', 'normal');

        $this->travel(2)->hours();
        app(TicketService::class)->transition($ok, 'in_progress');
        $this->assertFalse($ok->fresh()->sla_breached);

        $this->travel(3)->hours(); // 5 h, personne n'est arrivé pour B
        $this->assertSame(1, app(MaintenanceService::class)->markSlaBreaches());
        $this->assertTrue($late->fresh()->sla_breached);
        $this->assertSame(0, app(MaintenanceService::class)->markSlaBreaches());
    }

    public function test_warranty_alert_fires_within_30_days_only_once(): void
    {
        $manager = $this->staff('responsable_technique');
        $soon = $this->equipment(['manufacturer_warranty_until' => today()->addDays(20)]);
        $this->equipment(['manufacturer_warranty_until' => today()->addDays(60), 'name' => 'Plus tard']);

        $svc = app(MaintenanceService::class);
        $this->assertSame(1, $svc->alertWarranties());
        $this->assertSame(0, $svc->alertWarranties());
        $this->assertNotNull($soon->fresh()->manufacturer_warranty_alerted_on);
        Notification::assertSentTo($manager, StaffAlert::class, fn (StaffAlert $n) => str_contains($n->title, 'garantie'));
    }

    public function test_mtbf_mttr_and_availability_follow_the_documented_formulas(): void
    {
        $eq = $this->equipment(['installed_on' => '2026-01-01']);
        $from = Carbon::parse('2026-11-01 00:00:00');
        $to = Carbon::parse('2026-11-11 00:00:00'); // 240 h
        EquipmentFailure::query()->create(['equipment_id' => $eq->id, 'failed_at' => '2026-11-02 00:00:00', 'restored_at' => '2026-11-02 10:00:00']);
        EquipmentFailure::query()->create(['equipment_id' => $eq->id, 'failed_at' => '2026-11-05 00:00:00', 'restored_at' => '2026-11-05 14:00:00']);

        $m = app(ReliabilityMetrics::class)->forEquipment($eq, $from, $to);
        $this->assertSame(240.0, (float) $m['hours']);
        $this->assertSame(24.0, (float) $m['downtime']);
        $this->assertSame(2, $m['failures']);
        $this->assertSame(108.0, (float) $m['mtbf']); // (240 − 24) / 2
        $this->assertSame(12.0, (float) $m['mttr']);   // (10 + 14) / 2
        $this->assertSame(90.0, (float) $m['availability']); // 216 / 240

        // Aucune panne : MTBF et MTTR non définis, disponibilité 100 %.
        $clean = $this->equipment(['installed_on' => '2026-01-01', 'name' => 'Sans panne']);
        $m2 = app(ReliabilityMetrics::class)->forEquipment($clean, $from, $to);
        $this->assertNull($m2['mtbf']);
        $this->assertNull($m2['mttr']);
        $this->assertSame(100.0, (float) $m2['availability']);
    }

    public function test_qr_scan_requires_login_and_gmao_permission(): void
    {
        $eq = $this->equipment();
        $url = route('equipment.scan', $eq->qr_token);

        $this->get($url)->assertRedirect();
        $this->actingAs($this->staff('commercial'))->get($url)->assertForbidden();
        $this->actingAs($this->staff('technicien'))->get($url)->assertOk()->assertSee($eq->code)->assertSee('Onduleur 5 kVA');
        $this->actingAs($this->staff('technicien'))->get(route('equipment.scan', str_repeat('a', 32)))->assertNotFound();
    }
}
