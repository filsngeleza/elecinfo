<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\Settings;
use App\Filament\Resources\QuoteResource\Pages\ViewQuote;
use App\Filament\Resources\TicketResource\Pages\ViewTicket;
use App\Models\PriceItem;
use App\Models\Quote;
use App\Models\QuoteRequest;
use App\Models\Sequence;
use App\Models\Ticket;
use App\Services\SettingsRepository;
use App\Services\TicketService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Écrans de l'aide automatique (M19) : pages, validation de la qualification, lignes de devis suggérées, paramètre de l'assistant. */
class AiScreensTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    public function test_ai_screens_render_and_act(): void
    {
        $this->seedRoles();
        Notification::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $tech = $this->staff('responsable_technique');
        $this->actingAs($tech);
        $t = app(TicketService::class)->create(['client_id' => $this->client()->id, 'domain' => 'informatique', 'type' => 'depannage', 'priority' => 'normal', 'title' => 'Incendie', 'description' => 'Fumée dans le tableau électrique']);
        $this->get("/admin/tickets/{$t->id}")->assertOk()->assertSee('Qualification suggérée')->assertSee('Urgente');
        Livewire::test(ViewTicket::class, ['record' => $t->id])->callAction('reviewQualification')->assertNotified('Qualification validée.');
        $this->assertSame(0, $t->aiSuggestions()->where('status', 'pending')->count());
        $this->assertSame('corrected', $t->aiSuggestions()->where('field', 'priority')->sole()->status);
        $this->get('/admin/documents/recherche?q=schema+tableau')->assertOk()->assertSee('Aucun document ne correspond');
        $this->get('/admin/pilotage/aide-automatique')->assertOk()->assertSee('1 validée(s), 0 corrigée(s)')->assertSee('1 validée(s), 1 corrigée(s)');

        // Lignes de devis suggérées, ajoutées seulement si le commercial les coche.
        $sales = $this->staff('responsable_commercial');
        $this->flushSession();
        $this->actingAs($sales);
        $pi = PriceItem::query()->create(['code' => 'PV-550', 'domain' => 'solaire', 'name' => 'Panneau 550 Wc', 'unit' => 'u', 'unit_price' => 120, 'currency' => 'USD', 'is_active' => true]);
        $mk = function (string $status) use ($pi) {
            $c = $this->client();
            $qr = QuoteRequest::query()->create(['reference' => Sequence::next('quote_request', 'DMD'), 'client_id' => $c->id, 'domain' => 'solaire', 'description' => 'kit']);
            $q = Quote::query()->create(['group_uuid' => (string) Str::uuid(), 'client_id' => $c->id, 'quote_request_id' => $qr->id, 'title' => 'Kit', 'status' => $status, 'currency' => 'USD', 'tax_rate' => 0, 'created_by' => auth()->id()]);
            if ($status !== 'draft') {
                $q->items()->create(['price_item_id' => $pi->id, 'description' => 'Panneau', 'quantity' => 4, 'unit' => 'u', 'unit_price' => 120, 'position' => 1]);
            }

            return $q;
        };
        $mk('accepted');
        $mk('accepted');
        $mk('converted');
        $draft = $mk('draft');
        Livewire::test(ViewQuote::class, ['record' => $draft->id])->callAction('suggestLines', ['items' => [(string) $pi->id]])
            ->assertNotified('1 ligne(s) ajoutée(s) : vérifiez quantités et prix.');
        $this->assertSame(480.0, (float) $draft->fresh()->subtotal);

        // Paramètre : l'assistant public reste désactivé tant que la direction ne l'active pas.
        $this->flushSession();
        $this->actingAs($this->staff('super_admin'));
        $this->get('/admin/settings')->assertOk()->assertSee('Afficher l\'assistant sur le site public');
        Livewire::test(Settings::class)->set('data.ai_assistant_enabled', true)->call('save');
        $this->assertTrue((bool) app(SettingsRepository::class)->get('ai_assistant_enabled'));
        $this->get('/admin/stock/prevision')->assertOk()->assertSee('Prévision');
        $this->get('/admin/documents/recherche')->assertOk();
        $this->assertTrue(Ticket::query()->exists());
    }
}
