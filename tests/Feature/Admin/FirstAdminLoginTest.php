<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\Pages\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Le super administrateur créé (ou réinitialisé) depuis ADMIN_EMAIL / ADMIN_PASSWORD peut se connecter. */
class FirstAdminLoginTest extends TestCase
{
    use RefreshDatabase;

    private function setAdminEnv(string $email, string $password): void
    {
        foreach (['ADMIN_EMAIL' => $email, 'ADMIN_PASSWORD' => $password] as $k => $v) {
            putenv("$k=$v");
            $_ENV[$k] = $_SERVER[$k] = $v;
        }
    }

    protected function tearDown(): void
    {
        foreach (['ADMIN_EMAIL', 'ADMIN_PASSWORD'] as $k) {
            putenv($k);
            unset($_ENV[$k], $_SERVER[$k]);
        }
        parent::tearDown();
    }

    private function assertCanLogIn(string $email, string $password): void
    {
        filament()->setCurrentPanel(filament()->getPanel('admin'));
        Livewire::test(Login::class)
            ->fillForm(['email' => $email, 'password' => $password])
            ->call('authenticate')
            ->assertHasNoFormErrors();
        $this->assertAuthenticatedAs(User::query()->where('email', $email)->firstOrFail());
    }

    public function test_seeded_admin_can_log_in(): void
    {
        $this->setAdminEnv('premier.admin@example.test', 'Provisoire2026x');
        $this->seed();

        $this->assertCanLogIn('premier.admin@example.test', 'Provisoire2026x');
    }

    public function test_admin_command_creates_then_resets_password(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->setAdminEnv('premier.admin@example.test', 'Provisoire2026x');
        $this->artisan('elecinfo:admin')->expectsOutputToContain('créé')->assertSuccessful();

        $this->setAdminEnv('premier.admin@example.test', 'Nouveau2026y');
        $this->artisan('elecinfo:admin')->expectsOutputToContain('réinitialisé')->assertSuccessful();
        $this->assertSame(1, User::query()->where('email', 'premier.admin@example.test')->count());

        $this->assertCanLogIn('premier.admin@example.test', 'Nouveau2026y');
    }

    public function test_admin_command_does_nothing_without_env(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->setAdminEnv('', '');
        $this->artisan('elecinfo:admin')->expectsOutputToContain('aucun changement')->assertSuccessful();
        $this->assertSame(0, User::query()->count());
    }
}
