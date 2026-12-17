<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\Settings;
use App\Filament\Resources\InvoiceResource\Pages\ViewInvoice;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Support\Rbac;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use LogicException;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Administration générale (M20) : moindre privilège pour chaque rôle, séparation des tâches, désactivation immédiate, journal immuable. */
class AdministrationTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Notification::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_every_role_sees_only_the_menus_its_permissions_allow(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertCount(17, Rbac::matrix());
        foreach (array_keys(Rbac::matrix()) as $role) {
            $user = $this->staff($role);
            $this->app->forgetScopedInstances(); // menu recalculé comme à chaque requête réelle
            $this->flushSession();
            $this->actingAs($user);
            $permissions = $user->getAllPermissions()->pluck('name')->all();

            if ($permissions === []) {
                // Rôle sans permission : aucun menu, aucune donnée.
                foreach ($panel->getResources() as $resource) {
                    $this->assertFalse($resource::canViewAny(), "$role ne doit pas voir $resource");
                }
                $html = $this->get('/admin')->assertOk()->getContent();
                foreach ($panel->getResources() as $resource) {
                    $this->assertStringNotContainsString('href="'.$resource::getUrl('index').'"', $html, "$role voit le menu $resource");
                }

                continue;
            }

            $html = $this->get('/admin')->assertOk()->getContent();
            foreach ($panel->getResources() as $resource) {
                if (! $resource::shouldRegisterNavigation() || ! $resource::hasPage('index')) {
                    continue;
                }
                $link = 'href="'.$resource::getUrl('index').'"';
                if ($resource::canViewAny()) {
                    $this->assertStringContainsString($link, $html, "$role devrait voir le menu $resource");
                } else {
                    $this->assertStringNotContainsString($link, $html, "$role ne devrait pas voir le menu $resource");
                }
            }
            foreach ($panel->getPages() as $page) {
                if ($page::shouldRegisterNavigation() && ! $page::canAccess()) {
                    $this->assertStringNotContainsString('href="'.$page::getUrl().'"', $html, "$role ne devrait pas voir la page $page");
                }
            }
        }

        // Accès direct refusé, pas seulement le menu caché.
        $this->flushSession();
        $this->actingAs($this->staff('technicien'))->get('/admin/invoices')->assertForbidden();
        $this->get('/admin/audit-logs')->assertForbidden();
    }

    public function test_the_author_of_an_invoice_cannot_issue_it_alone(): void
    {
        $author = $this->staff('comptable');
        $inv = Invoice::query()->create(['type' => 'final', 'status' => 'draft', 'client_id' => $this->client()->id, 'title' => 'Travaux', 'currency' => 'USD', 'created_by' => $author->id]);
        $inv->items()->create(['description' => 'Pose', 'quantity' => 1, 'unit' => 'u', 'unit_price' => 100, 'position' => 1]);

        $this->actingAs($author);
        Livewire::test(ViewInvoice::class, ['record' => $inv->id])->callAction('issue')
            ->assertNotified('Séparation des tâches : ce document doit être émis par une autre personne que celle qui l\'a préparé.');
        $this->assertSame('draft', $inv->fresh()->status);

        $this->flushSession();
        $this->actingAs($this->staff('responsable_financier'));
        Livewire::test(ViewInvoice::class, ['record' => $inv->id])->callAction('issue')->assertNotified('Document émis.');
        $this->assertNotSame('draft', $inv->fresh()->status);
    }

    public function test_a_deactivated_user_loses_access_immediately(): void
    {
        config(['session.driver' => 'database']);
        $staff = $this->staff('comptable');
        $token = $staff->createToken('test')->plainTextToken;
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $staff->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($staff)->get('/admin')->assertOk();
        $staff->update(['is_active' => false]);

        $this->assertSame(0, DB::table('sessions')->where('user_id', $staff->id)->count());
        $this->assertSame(0, $staff->tokens()->count());
        $this->assertNotEmpty($token);
        $this->get('/admin')->assertForbidden();               // back-office refusé
        $this->get('/fr/espace-client')->assertRedirect('/');  // ailleurs : déconnecté
        $this->assertGuest();
    }

    public function test_settings_changes_are_logged_and_the_audit_log_cannot_be_altered(): void
    {
        $this->actingAs($this->staff('super_admin'));
        Livewire::test(Settings::class)->set('data.dunning_days', '5, 20')->call('save');
        $log = AuditLog::query()->where('event', 'settings.updated')->latest('id')->firstOrFail();
        $this->assertContains('dunning_days', $log->changes['keys']);

        $this->expectException(LogicException::class);
        $log->update(['event' => 'falsifié']);
    }
}
