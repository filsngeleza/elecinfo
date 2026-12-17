<?php

namespace Tests\Feature\Business;

use App\Ai\Assist;
use App\Ai\RequestClassifier;
use App\Ai\SiteAssistant;
use App\Filament\Resources\DocumentResource;
use App\Models\AiSuggestion;
use App\Models\Document;
use App\Models\Faq;
use App\Models\PriceItem;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteRequest;
use App\Models\Sequence;
use App\Models\Service;
use App\Models\ShopOrder;
use App\Models\StockItem;
use App\Models\Ticket;
use App\Models\Warehouse;
use App\Services\SettingsRepository;
use App\Services\StockService;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Aide automatique (M19) : chaque aide respecte sa règle de prudence (sources publiées, droits, validation humaine, seuils). */
class AiAssistTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Notification::fake();
    }

    private function ticket(string $title, string $description, array $attrs = []): Ticket
    {
        $t = app(TicketService::class)->create(['client_id' => $this->client()->id, 'domain' => $attrs['domain'] ?? 'electricite', 'type' => 'depannage', 'priority' => 'normal', 'title' => $title, 'description' => $description]);
        if ($attrs) {
            $t->forceFill($attrs)->saveQuietly();
        }

        return $t->fresh();
    }

    public function test_site_assistant_answers_only_from_published_content_and_otherwise_points_to_a_human(): void
    {
        Service::query()->create(['domain' => 'solaire', 'slug' => ['fr' => 'solaire', 'en' => 'solar'], 'title' => ['fr' => 'Installation de panneaux solaires', 'en' => 'Solar panel installation'],
            'summary' => ['fr' => 'Kits solaires avec batteries et onduleurs, entretien des panneaux.', 'en' => 'Solar kits.'], 'status' => 'published']);
        Service::query()->create(['domain' => 'electricite', 'slug' => ['fr' => 'groupe', 'en' => 'genset'], 'title' => ['fr' => 'Groupes électrogènes', 'en' => 'Gensets'],
            'summary' => ['fr' => 'Vente de groupes électrogènes.', 'en' => 'x'], 'status' => 'draft']);
        Faq::query()->create(['topic' => 'solaire', 'question' => ['fr' => 'Combien de temps durent les batteries ?', 'en' => 'How long do batteries last?'], 'answer' => ['fr' => 'Une batterie lithium dure en général 8 à 10 ans.', 'en' => '8 to 10 years.'], 'is_visible' => true]);

        // Désactivé par défaut : l'adresse n'existe pas.
        $this->postJson('/fr/assistant', ['question' => 'entretien des panneaux solaires'])->assertNotFound();
        $this->get('/fr')->assertDontSee('Assistant ELECINFO');

        app(SettingsRepository::class)->set('ai_assistant_enabled', true);
        $this->get('/fr')->assertSee('Assistant ELECINFO');
        $r = $this->postJson('/fr/assistant', ['question' => 'Entretien des panneaux solaires ?'])->assertOk()->json();
        $this->assertTrue($r['answered']);
        $this->assertSame('Installation de panneaux solaires', $r['results'][0]['title']);
        $this->assertStringContainsString('/fr/', $r['results'][0]['url']);

        $faq = $this->postJson('/fr/assistant', ['question' => 'durée des batteries lithium'])->json();
        $this->assertContains('Combien de temps durent les batteries ?', array_column($faq['results'], 'title'));

        // Contenu non publié ignoré ; sans réponse fiable, orientation vers un conseiller.
        $none = $this->postJson('/fr/assistant', ['question' => 'prix groupe électrogène'])->json();
        $this->assertFalse($none['answered']);
        $this->assertSame([], $none['results']);
        $this->assertNotEmpty($none['human']['contact']);
        $this->assertSame(1, DB::table('ai_assistant_logs')->where('answered', false)->count());

        DB::table('ai_assistant_logs')->update(['created_at' => now()->subDays(91)]);
        $this->assertSame(3, SiteAssistant::purge());
    }

    public function test_incoming_requests_are_classified_and_corrections_are_tracked(): void
    {
        $t = $this->ticket('Fumée au tableau électrique', 'Odeur de brûlé, plus de courant dans la maison, le disjoncteur saute.');
        $s = AiSuggestion::query()->whereMorphedTo('subject', $t)->get()->keyBy('field');
        $this->assertSame('urgent', $s['priority']->suggested);
        $this->assertSame('electricite', $s['domain']->suggested);
        $this->assertSame('depannage', $s['type']->suggested);

        $qr = QuoteRequest::query()->create(['reference' => Sequence::next('quote_request', 'DMD'), 'client_id' => $this->client()->id, 'domain' => 'solaire', 'description' => 'Je veux installer un réseau wifi et un serveur pour mon bureau']);
        $this->assertSame('informatique', $qr->aiSuggestions()->sole()->suggested);

        // Validation humaine : l'intervention passe en urgente (suggestion confirmée) ; la demande reste « solaire » (suggestion corrigée).
        $t->forceFill(['priority' => 'urgent'])->saveQuietly();
        $user = $this->staff('responsable_technique');
        $classifier = app(RequestClassifier::class);
        $this->assertSame(3, $classifier->review($t->fresh(), $user));
        $this->assertSame(1, $classifier->review($qr, $user));
        $this->assertSame('corrected', $qr->aiSuggestions()->sole()->status);
        $this->assertSame('solaire', $qr->aiSuggestions()->sole()->final);

        $stats = $classifier->stats();
        $this->assertSame(['reviewed' => 2, 'corrected' => 1, 'rate' => 50.0], $stats['domain']);
        $this->assertSame(0, $stats['pending']);
    }

    public function test_document_search_cites_sources_and_respects_access_rights(): void
    {
        Document::query()->create(['title' => 'Schéma unifilaire tableau hôtel', 'category' => 'schema', 'tags' => ['hotel'], 'tags_index' => 'hotel', 'description' => 'Tableau général basse tension']);
        Document::query()->create(['title' => 'Contrat maintenance hôtel', 'category' => 'contrat', 'tags_index' => 'hotel', 'description' => 'Contrat tableau']);

        $tech = $this->staff('technicien');
        $this->actingAs($tech);
        $titles = array_map(fn ($r) => $r['document']->title, app(Assist::class)->searchDocuments(DocumentResource::getEloquentQuery(), 'le schéma du tableau de l\'hôtel'));
        $this->assertSame(['Schéma unifilaire tableau hôtel'], $titles); // contrat invisible pour un technicien

        $this->actingAs($this->staff('responsable_financier'));
        $all = app(Assist::class)->searchDocuments(DocumentResource::getEloquentQuery(), 'tableau hôtel');
        $this->assertCount(2, $all);
        $this->assertContains('tableau', $all[0]['matched']);
    }

    public function test_quote_line_suggestions_need_enough_history_and_exclude_existing_lines(): void
    {
        $panel = PriceItem::query()->create(['code' => 'PV-550', 'domain' => 'solaire', 'name' => 'Panneau 550 Wc', 'unit' => 'u', 'unit_price' => 120, 'currency' => 'USD', 'is_active' => true]);
        $bat = PriceItem::query()->create(['code' => 'BAT-200', 'domain' => 'solaire', 'name' => 'Batterie 200 Ah', 'unit' => 'u', 'unit_price' => 400, 'currency' => 'USD', 'is_active' => true]);
        $rare = PriceItem::query()->create(['code' => 'X', 'domain' => 'solaire', 'name' => 'Rare', 'unit' => 'u', 'unit_price' => 1, 'currency' => 'USD', 'is_active' => true]);
        $quote = function (string $status, array $items) {
            $client = $this->client();
            $qr = QuoteRequest::query()->create(['reference' => Sequence::next('quote_request', 'DMD'), 'client_id' => $client->id, 'domain' => 'solaire', 'description' => 'x']);
            $q = Quote::query()->create(['group_uuid' => (string) Str::uuid(), 'client_id' => $client->id, 'quote_request_id' => $qr->id, 'title' => 'Kit', 'status' => $status, 'currency' => 'USD']);
            foreach ($items as $i => [$pi, $qty]) {
                $q->items()->create(['price_item_id' => $pi->id, 'description' => $pi->name, 'quantity' => $qty, 'unit' => 'u', 'unit_price' => $pi->unit_price, 'position' => $i + 1]);
            }

            return $q;
        };
        $quote('accepted', [[$panel, 4], [$bat, 2]]);
        $quote('converted', [[$panel, 8], [$bat, 4], [$rare, 1]]);
        $draft = $quote('draft', [[$bat, 1]]);

        $this->assertFalse(app(Assist::class)->quoteLineSuggestions($draft)['enough']); // 2 devis acceptés < 3

        $quote('accepted', [[$panel, 6]]);
        $quote('refused', [[$rare, 1]]);
        $s = app(Assist::class)->quoteLineSuggestions($draft);
        $this->assertTrue($s['enough']);
        $this->assertSame(3, $s['history']);
        $this->assertSame(['PV-550'], array_map(fn ($i) => $i['price_item']->code, $s['items'])); // batterie déjà présente, « Rare » trop peu fréquent
        $this->assertEqualsWithDelta(6, $s['items'][0]['quantity'], 0.01);
        $this->assertEquals(100, $s['items'][0]['share']);
    }

    public function test_diagnostic_hints_and_report_summary_are_marked_and_based_on_history(): void
    {
        $this->ticket('Onduleur en défaut', 'Onduleur solaire affiche erreur batterie basse', ['status' => 'closed', 'resolution' => 'Remplacement du fusible batterie et resserrage des cosses. Test en charge OK.', 'domain' => 'solaire']);
        $this->ticket('Prise grillée', 'Prise de la cuisine noircie', ['status' => 'resolved', 'resolution' => 'Prise remplacée.']);
        $new = $this->ticket('Onduleur bip', 'Onduleur qui sonne, erreur batterie', ['domain' => 'solaire']);

        $hints = app(Assist::class)->similarTickets($new);
        $this->assertCount(1, $hints);
        $this->assertStringContainsString('fusible batterie', $hints[0]['resolution']);

        $this->assertNull(app(Assist::class)->ticketSummary($new));
        $new->forceFill(['resolution' => 'Batterie remplacée. Paramètres de l\'onduleur réglés. Client formé.', 'materials' => 'Batterie 200 Ah'])->saveQuietly();
        $summary = app(Assist::class)->ticketSummary($new->fresh());
        $this->assertStringContainsString('Travaux : Batterie remplacée. Paramètres de l\'onduleur réglés.', $summary);
        $this->assertStringNotContainsString('Client formé', $summary);
        $this->assertStringContainsString('Matériel : Batterie 200 Ah', $summary);

        $this->actingAs($this->staff('responsable_technique'))->get("/admin/tickets/{$new->id}")->assertOk()
            ->assertSee('Générée automatiquement')->assertSee('À valider par un technicien qualifié');
    }

    public function test_complementary_products_appear_only_with_a_large_enough_catalog(): void
    {
        $mk = fn (string $name) => Product::query()->create(['sku' => 'P-'.uniqid(), 'category' => 'solaire', 'name' => ['fr' => $name, 'en' => $name], 'slug' => ['fr' => Str::slug($name), 'en' => Str::slug($name)],
            'price' => 100, 'currency' => 'USD', 'show_price' => true, 'orderable' => true, 'status' => 'published']);
        [$panel, $cable, $bracket] = [$mk('Panneau 550'), $mk('Câble solaire'), $mk('Support toit')];
        $client = $this->client();
        $order = function (array $products, string $status = 'delivered') use ($client) {
            $o = ShopOrder::query()->create(['number' => 'CMD-'.uniqid(), 'client_id' => $client->id, 'status' => $status, 'fulfilment' => 'pickup', 'contact_phone' => '+243810000000', 'payment_method' => 'cash', 'currency' => 'USD', 'subtotal' => 0, 'total' => 0]);
            foreach ($products as $p) {
                $o->items()->create(['product_id' => $p->id, 'description' => 'x', 'quantity' => 1, 'unit_price' => 100, 'line_total' => 100]);
            }
        };
        $order([$panel, $cable]);
        $order([$panel, $cable]);
        $order([$panel, $bracket]);
        $order([$panel, $bracket], 'cancelled');

        $this->assertTrue(app(Assist::class)->complementaryProducts($panel)->isEmpty()); // catalogue de 3 produits < 20

        config(['ai.recommendations.min_catalog' => 3]);
        $this->assertSame(['Câble solaire'], app(Assist::class)->complementaryProducts($panel)->map(fn ($p) => $p->tr('name'))->all());
        $this->get('/fr/boutique/'.$panel->slugFor('fr'))->assertOk()->assertSee('Souvent commandés avec ce produit')->assertSee('Câble solaire');
    }

    public function test_stock_forecast_requires_twelve_months_of_history(): void
    {
        Carbon::setTestNow('2027-12-15 10:00:00');
        $loc = Warehouse::query()->create(['code' => 'KAL', 'name' => 'Dépôt'])->locations()->create(['code' => 'A1', 'is_default' => true]);
        $old = StockItem::query()->create(['sku' => 'CAB', 'name' => 'Câble 6 mm²', 'category' => 'electricite', 'unit' => 'm']);
        $new = StockItem::query()->create(['sku' => 'BAT', 'name' => 'Batterie', 'category' => 'solaire']);
        $sk = $this->staff('gestionnaire_stock');
        $stock = app(StockService::class);

        Carbon::setTestNow('2026-11-02 10:00:00');
        $stock->receive($old, $loc, 1000, 1, 'initial', null, $sk);
        foreach (range(0, 11) as $i) { // décembre 2026 → novembre 2027 : 10 m/mois, sauf 40 m/mois sur les 3 derniers mois
            Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00')->addMonthsNoOverflow($i));
            $stock->issue($old, $loc, $i >= 9 ? 40 : 10, 'sale', null, $sk, [], 'Vente comptoir');
        }
        Carbon::setTestNow('2027-10-01 10:00:00');
        $stock->receive($new, $loc, 5, 100, 'initial', null, $sk);
        Carbon::setTestNow('2027-12-15 10:00:00');

        $f = app(Assist::class)->stockForecast();
        $this->assertSame(1, $f['insufficient']);
        $this->assertCount(1, $f['rows']);
        $r = $f['rows'][0];
        $this->assertSame('CAB', $r['item']->sku);
        $this->assertEqualsWithDelta(17.5, $r['avg12'], 0.01);  // (9 × 10 + 3 × 40) / 12
        $this->assertEqualsWithDelta(40, $r['avg3'], 0.01);
        $this->assertEqualsWithDelta(28.75, $r['forecast'], 0.01);
        $this->assertEqualsWithDelta(790 / 28.75, $r['coverage'], 0.1);
        Carbon::setTestNow();
    }
}
