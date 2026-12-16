<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketService;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Notification::fake();
    }

    private function clientUser(): User
    {
        $client = $this->client();
        $u = User::factory()->create(['is_staff' => false, 'client_id' => $client->id, 'password' => 'MotDePasse2026']);
        $u->assignRole('client_particulier');

        return $u;
    }

    public function test_public_endpoints(): void
    {
        $this->seed(ContentSeeder::class);
        $this->getJson('/api/v1/company')->assertOk()->assertJsonPath('data.email', 'contact@elecinfo.pro');
        $this->getJson('/api/v1/services', ['Accept-Language' => 'en'])->assertOk()->assertJsonFragment(['slug' => 'solar-energy']);
        $this->postJson('/api/v1/solar/simulate', ['appliances' => [['name' => 'TV', 'watts' => 100, 'qty' => 1, 'hours_day' => 4, 'hours_night' => 4]], 'autonomy_days' => 1, 'system_voltage' => 24, 'battery_type' => 'lithium'])
            ->assertOk()->assertJsonPath('data.daily_kwh', 0.8);
    }

    public function test_token_flow_and_client_isolation(): void
    {
        $u = $this->clientUser();
        $this->postJson('/api/v1/auth/token', ['email' => $u->email, 'password' => 'mauvais', 'device_name' => 'test'])->assertUnprocessable();
        $token = $this->postJson('/api/v1/auth/token', ['email' => $u->email, 'password' => 'MotDePasse2026', 'device_name' => 'test'])->assertCreated()->json('token');

        $other = app(TicketService::class)->create(['client_id' => $this->client()->id, 'domain' => 'electricite', 'title' => 'Autre', 'description' => 'Ticket d\'un autre client']);
        $h = ['Authorization' => 'Bearer '.$token];

        $ref = $this->postJson('/api/v1/tickets', ['domain' => 'solaire', 'type' => 'depannage', 'priority' => 'high', 'description' => 'Onduleur en défaut depuis hier soir.', 'site_address' => '1, avenue Test', 'commune' => 'Kalamu'], $h)
            ->assertCreated()->json('data.reference');
        $this->getJson('/api/v1/tickets', $h)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.reference', $ref);
        $this->getJson('/api/v1/tickets/'.$other->reference, $h)->assertNotFound();
        $this->assertSame('high', Ticket::query()->where('reference', $ref)->value('priority'));

        $this->deleteJson('/api/v1/auth/token', [], $h)->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', $h)->assertUnauthorized();
    }

    public function test_staff_cannot_get_api_token(): void
    {
        $s = $this->staff('commercial', ['password' => 'MotDePasse2026']);
        $this->postJson('/api/v1/auth/token', ['email' => $s->email, 'password' => 'MotDePasse2026', 'device_name' => 'x'])->assertUnprocessable();
    }

    public function test_unauthenticated_gets_json_401(): void
    {
        $this->get('/api/v1/me')->assertUnauthorized();
    }
}
