<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

/** Une messagerie indisponible ne doit pas provoquer d'erreur 500 sur la réinitialisation du mot de passe. */
class PasswordResetMailFailureTest extends TestCase
{
    use RefreshDatabase;

    private function failingMail(): void
    {
        Notification::shouldReceive('send')->andThrow(new TransportException('Authentification SMTP refusée'));
        Notification::shouldReceive('sendNow')->andThrow(new TransportException('Authentification SMTP refusée'));
    }

    public function test_admin_reset_request_shows_a_message_when_mail_fails(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create(['email' => 'admin@example.test', 'is_staff' => true, 'is_active' => true]);
        $admin->assignRole('super_admin');
        $this->get('/admin/password-reset/request')->assertOk();
        $this->failingMail();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => 'admin@example.test'])
            ->call('request')
            ->assertNotified(__('L\'e-mail n\'a pas pu être envoyé'));
    }

    public function test_public_reset_request_shows_a_message_when_mail_fails(): void
    {
        User::factory()->create(['email' => 'client@example.test']);
        $this->failingMail();

        $this->from(route('fr.password.request'))
            ->post(route('fr.password.email'), ['email' => 'client@example.test'])
            ->assertRedirect(route('fr.password.request'))
            ->assertSessionHasErrors('email');
    }
}
