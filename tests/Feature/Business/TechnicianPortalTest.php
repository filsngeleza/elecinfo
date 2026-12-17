<?php

namespace Tests\Feature\Business;

use App\Models\Incident;
use App\Models\ProjectExpense;
use App\Models\Ticket;
use App\Models\TicketMaterial;
use App\Models\User;
use App\Notifications\StaffAlert;
use App\Services\ProjectService;
use App\Services\SettingsRepository;
use App\Services\TechnicianService;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Portail technicien (M13) : missions, saisies hors ligne sans doublon, pointage, matériel, incidents, photos, signature. */
class TechnicianPortalTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    private User $tech;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Notification::fake();
        Storage::fake('local');
        $this->tech = $this->staff('technicien');
        $boss = $this->staff('responsable_technique');
        $this->ticket = app(TicketService::class)->create(['client_id' => $this->client(['email' => 'secret@example.test'])->id, 'domain' => 'electricite', 'title' => 'Disjonctions répétées', 'description' => 'Le tableau disjoncte.', 'scheduled_at' => now()->addHour()], $boss);
        app(TicketService::class)->assign($this->ticket, [$this->tech->id], $boss);
        app(TicketService::class)->transition($this->ticket, 'planned', $boss);
    }

    private function op(string $type, array $data, ?string $uuid = null, ?string $at = null): array
    {
        return ['uuid' => $uuid ?? (string) Str::uuid(), 'type' => $type, 'at' => $at ?? now()->toIso8601String(), 'data' => ['ticket_id' => $this->ticket->id, ...$data]];
    }

    private function sync(array $ops, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->tech)->postJson(route('tech.sync'), ['ops' => $ops])->assertOk()->json('results');
    }

    public function test_technician_sees_only_own_missions_without_unneeded_client_data(): void
    {
        $other = app(TicketService::class)->create(['client_id' => $this->client()->id, 'domain' => 'informatique', 'title' => 'Mission d\'un collègue', 'description' => 'x'], $this->tech);

        $this->actingAs($this->tech)->get(route('tech.app'))->assertOk()->assertSee('techApp');
        $json = $this->getJson(route('tech.data'))->assertOk();
        $this->assertSame([$this->ticket->id], collect($json->json('missions'))->pluck('id')->all());
        $this->assertStringNotContainsString('secret@example.test', $json->getContent(), 'L\'e-mail du client n\'est pas nécessaire à la mission.');
        $this->assertStringNotContainsString($other->title, $json->getContent());

        $this->actingAs($this->staff('commercial'))->get(route('tech.app'))->assertForbidden();
    }

    public function test_offline_entries_are_synchronised_without_duplicates(): void
    {
        $status = $this->op('status', ['status' => 'en_route']);
        $note = $this->op('note', ['note' => 'Client absent, attente 10 min']);

        $first = $this->sync([$status, $note]);
        $this->assertSame(['ok', 'ok'], array_column($first, 'result'));
        $again = $this->sync([$status, $note]); // même lot rejoué après une coupure
        $this->assertTrue($again[0]['duplicate']);
        $this->assertSame('en_route', $this->ticket->fresh()->status);
        $this->assertSame(1, $this->ticket->events()->where('note', 'Client absent, attente 10 min')->count());

        $intruder = $this->staff('technicien');
        $r = $this->sync([$this->op('note', ['note' => 'x'])], $intruder);
        $this->assertSame('rejected', $r[0]['result'], 'Un technicien non affecté ne peut rien saisir.');
    }

    public function test_clocked_hours_feed_the_project_cost(): void
    {
        app(SettingsRepository::class)->set('technician_hourly_cost', 12);
        $pm = $this->staff('chef_projet');
        $project = app(ProjectService::class)->create(['type' => 'electrique', 'title' => 'Rénovation', 'client_id' => $this->ticket->client_id, 'manager_id' => $pm->id], $pm);
        $this->ticket->update(['project_id' => $project->id]);

        $start = now()->subMinutes(90);
        $this->sync([$this->op('clock_in', [], null, $start->toIso8601String()), $this->op('clock_out', [])]);
        $entry = $this->ticket->timeEntries()->first();
        $this->assertSame(90, $entry->minutes);
        $this->assertEquals(18.0, (float) $entry->cost);
        $expense = ProjectExpense::query()->where('project_id', $project->id)->first();
        $this->assertSame('heures', $expense->source);
        $this->assertEquals(18.0, (float) $expense->amount);
    }

    public function test_declared_material_is_validated_by_a_manager(): void
    {
        $this->sync([$this->op('material', ['description' => 'Disjoncteur 20 A', 'quantity' => 2])]);
        $m = TicketMaterial::query()->firstOrFail();
        $this->assertSame('declared', $m->status);

        app(TechnicianService::class)->validateMaterial($m, $this->staff('responsable_technique'));
        $this->assertSame('validated', $m->fresh()->status);
    }

    public function test_safety_incident_notifies_technical_managers_immediately(): void
    {
        $managers = User::role('responsable_technique')->get();
        $this->sync([$this->op('incident', ['type' => 'safety', 'severity' => 'high', 'description' => 'Câble dénudé sous tension dans le local technique'])]);

        $this->assertSame('safety', Incident::query()->firstOrFail()->type);
        Notification::assertSentTo($managers, StaffAlert::class);

        $this->sync([$this->op('incident', ['type' => 'equipment', 'description' => 'Pince ampèremétrique cassée'])]);
        Notification::assertSentToTimes($managers->first(), StaffAlert::class, 1);
    }

    public function test_photo_must_be_under_500_kb_after_compression(): void
    {
        $img = imagecreatetruecolor(200, 150);
        ob_start();
        imagejpeg($img, null, 80);
        $small = 'data:image/jpeg;base64,'.base64_encode(ob_get_clean());
        $big = 'data:image/jpeg;base64,'.base64_encode(str_repeat('a', 600 * 1024));

        $r = $this->sync([$this->op('photo', ['image' => $small]), $this->op('photo', ['image' => $big])]);
        $this->assertSame(['ok', 'rejected'], array_column($r, 'result'));
        $this->assertSame(1, $this->ticket->attachments()->count());
    }

    public function test_signed_intervention_can_no_longer_be_changed_by_the_technician(): void
    {
        $sig = 'data:image/png;base64,'.base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $r = $this->sync([$this->op('sign', ['name' => 'M. Client', 'signature' => $sig])]);
        $this->assertSame('rejected', $r[0]['result'], 'Le rapport est exigé avant la signature.');

        $this->sync([$this->op('status', ['status' => 'in_progress']), $this->op('report', ['report' => 'Remplacement du différentiel, essais concluants.']), $this->op('sign', ['name' => 'M. Client', 'signature' => $sig])]);
        $t = $this->ticket->fresh();
        $this->assertTrue($t->isSigned());
        $this->assertSame('resolved', $t->status);
        Storage::disk('local')->assertExists($t->signature_path);

        $r = $this->sync([$this->op('note', ['note' => 'Ajout après coup'])]);
        $this->assertSame('rejected', $r[0]['result']);

        $pdf = $this->get(route('tech.report', $t))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_technician_is_sent_to_the_field_portal_after_login(): void
    {
        $tech = $this->staff('technicien', ['password' => 'Motdepasse-solide-2027']);
        $this->post(route('fr.login.attempt'), ['email' => $tech->email, 'password' => 'Motdepasse-solide-2027'])->assertRedirect(route('tech.app'));
    }
}
