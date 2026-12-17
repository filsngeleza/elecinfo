<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Le lien de mot de passe envoyé à un membre du personnel ouvre bien la page du back-office (lien signé). */
class StaffPasswordResetLinkTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    public function test_staff_reset_link_is_signed_and_lets_the_user_set_a_password(): void
    {
        $this->seedRoles();
        $user = $this->staff('administrateur', ['email' => 'nouvel.admin@example.test']);
        Notification::fake();

        Password::broker()->sendResetLink(['email' => $user->email]);

        $url = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user, &$url) {
            $url = $n->toMail($user)->actionUrl;

            return true;
        });
        $this->assertStringContainsString('/admin/password-reset/reset', $url);
        $this->assertStringContainsString('signature=', $url);

        $this->get($url)->assertOk()->assertSee('mot de passe', false);
    }

    public function test_unsigned_link_is_still_refused(): void
    {
        $this->get('/admin/password-reset/reset?token=abc&email=x%40example.test')->assertForbidden();
    }

    public function test_client_reset_link_still_points_to_the_public_site(): void
    {
        $this->seedRoles();
        $client = User::factory()->create(['is_staff' => false, 'locale' => 'fr']);
        Notification::fake();
        Password::broker()->sendResetLink(['email' => $client->email]);
        Notification::assertSentTo($client, ResetPassword::class, fn (ResetPassword $n) => ! str_contains($n->toMail($client)->actionUrl, '/admin/'));
    }
}
