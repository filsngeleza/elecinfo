<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\BiDashboard;
use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Services\TicketService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Écran du tableau de bord de direction (M18) : rendu, filtres, exports Excel et PDF, droits par section. */
class BiScreensTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    public function test_dashboard_renders_filters_exports_and_respects_rights(): void
    {
        $this->seedRoles();
        Notification::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $inv = Invoice::query()->create(['type' => 'final', 'status' => 'draft', 'client_id' => $this->client()->id, 'title' => 'Travaux', 'currency' => 'USD', 'domain' => 'solaire']);
        $inv->items()->create(['description' => 'Pose', 'quantity' => 1, 'unit' => 'u', 'unit_price' => 1234, 'position' => 1]);
        app(InvoiceService::class)->issue($inv, $this->staff('responsable_financier'), today()->toDateString());
        $t = app(TicketService::class)->create(['client_id' => $this->client()->id, 'domain' => 'electricite', 'type' => 'depannage', 'priority' => 'normal', 'title' => 'Panne', 'description' => 'x']);
        $t->forceFill(['status' => 'resolved', 'resolved_at' => now(), 'satisfaction_rating' => 5, 'rated_at' => now()])->saveQuietly();

        $dg = $this->staff('directeur_general');
        $this->actingAs($dg)->get('/admin/pilotage/tableau-de-bord')->assertOk()
            ->assertSee('Chiffre d\'affaires')->assertSee('Performance des équipes')->assertSee('Satisfaction client')->assertSee('CA HT mensuel (USD)');
        $this->get("/admin/tickets/{$t->id}")->assertOk()->assertSee('5 / 5');

        $page = Livewire::test(BiDashboard::class)->call('preset', '12m')->set('domain', 'solaire')->set('currency', 'USD')->assertOk();
        foreach (array_keys(BiDashboard::SECTIONS) as $s) {
            $page->call('export', $s, 'xlsx')->assertFileDownloaded();
        }
        $page->call('export', 'revenue', 'pdf')->assertFileDownloaded();
        $page->call('export', 'all', 'pdf')->assertFileDownloaded();

        // Responsable technique : pas de données financières ; commercial : pas d'accès au tableau ; responsable commercial : pas la performance des équipes.
        $this->flushSession();
        $this->actingAs($this->staff('responsable_technique'))->get('/admin/pilotage/tableau-de-bord')->assertOk()
            ->assertSee('Performance des équipes')->assertDontSee('Chiffre d\'affaires')->assertDontSee('Créances clients');
        Livewire::test(BiDashboard::class)->call('export', 'revenue', 'xlsx')->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->staff('responsable_commercial'))->get('/admin/pilotage/tableau-de-bord')->assertOk()->assertDontSee('Performance des équipes');
        $this->flushSession();
        $this->actingAs($this->staff('commercial'))->get('/admin/pilotage/tableau-de-bord')->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->staff('technicien'))->get('/admin/pilotage/tableau-de-bord')->assertForbidden();
    }
}
