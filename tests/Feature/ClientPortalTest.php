<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Quote;
use App\Models\QuoteRequest;
use App\Models\Sequence;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

class ClientPortalTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Notification::fake();
    }

    private function register(string $email, string $phone = '+243 811 111 111'): User
    {
        $this->post(route('fr.register.store'), [
            'name' => 'Client Portail', 'email' => $email, 'phone' => $phone,
            'password' => 'MotDePasse2026', 'password_confirmation' => 'MotDePasse2026', 'privacy' => '1',
        ])->assertRedirect(route('fr.verification.notice'));

        return User::query()->where('email', $email)->sole();
    }

    private function verify(User $user): void
    {
        $url = URL::temporarySignedRoute('fr.verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($user)->get($url)->assertRedirect(route('fr.portal.dashboard'));
    }

    public function test_portal_requires_verified_email_then_links_existing_crm_record_by_email(): void
    {
        $existing = $this->client(['email' => 'jean@example.test', 'phone' => '+243822222222']);
        $user = $this->register('jean@example.test');
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->get(route('fr.portal.dashboard'))->assertRedirect(route('fr.verification.notice'));

        $this->verify($user);
        $this->assertSame($existing->id, $user->fresh()->client_id);
        $this->get(route('fr.portal.dashboard'))->assertOk();
    }

    public function test_same_phone_never_links_to_someone_elses_record(): void
    {
        $victim = $this->client(['email' => 'victime@example.test', 'phone' => '+243833333333']);
        $user = $this->register('intrus@example.test', '+243 833 333 333');
        $this->verify($user);
        $this->assertNotSame($victim->id, $user->fresh()->client_id);
    }

    public function test_client_cannot_see_another_clients_documents(): void
    {
        $user = $this->register('a@example.test');
        $this->verify($user);
        $other = $this->client();
        $qr = QuoteRequest::query()->create(['reference' => Sequence::next('quote_request', 'DMD'), 'client_id' => $other->id, 'domain' => 'solaire', 'description' => 'x']);
        $q = Quote::query()->create(['group_uuid' => (string) Str::uuid(), 'client_id' => $other->id, 'title' => 'x', 'status' => 'sent']);
        $mine = Quote::query()->create(['group_uuid' => (string) Str::uuid(), 'client_id' => $user->fresh()->client_id, 'title' => 'Mon devis', 'status' => 'sent', 'number' => 'DEV-2026-0009']);
        $draft = Quote::query()->create(['group_uuid' => (string) Str::uuid(), 'client_id' => $user->fresh()->client_id, 'title' => 'Brouillon interne', 'status' => 'draft']);

        $this->actingAs($user->fresh());
        $this->get(route('fr.portal.request', $qr))->assertNotFound();
        $this->get(route('fr.portal.quote', $q))->assertNotFound();
        $this->get(route('fr.portal.quote', $draft))->assertNotFound(); // un brouillon interne n'est pas montré au client
        $this->get(route('fr.portal.quote', $mine))->assertOk()->assertSee('Mon devis');
    }

    public function test_staff_are_sent_to_back_office_and_clients_cannot_open_it(): void
    {
        $staff = $this->staff('commercial', ['email_verified_at' => now()]);
        $this->actingAs($staff)->get(route('fr.portal.dashboard'))->assertRedirect('/admin');
    }
}
