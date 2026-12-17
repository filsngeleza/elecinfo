<?php

namespace Tests\Feature\Business;

use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\QuoteRequest;
use App\Models\Sequence;
use App\Models\StockItem;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\BiReports;
use App\Services\FinanceReports;
use App\Services\InvoiceService;
use App\Services\StockService;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Tableau de bord de direction (M18) : chaque indicateur égale le chiffre du module source. */
class BiReportsTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    private BiReports $bi;

    private array $f = ['from' => '2027-01-01', 'to' => '2027-03-31', 'domain' => null, 'currency' => null];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Notification::fake();
        Carbon::setTestNow('2027-04-02 10:00:00');
        $this->bi = app(BiReports::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function invoice(string $issuedOn, float $amount, string $domain = 'solaire', string $currency = 'USD', bool $issue = true): Invoice
    {
        $inv = Invoice::query()->create(['type' => 'final', 'status' => 'draft', 'client_id' => $this->client()->id, 'title' => 'Travaux', 'currency' => $currency, 'domain' => $domain]);
        $inv->items()->create(['description' => 'Pose', 'quantity' => 1, 'unit' => 'u', 'unit_price' => $amount, 'position' => 1]);
        if ($issue) {
            app(InvoiceService::class)->issue($inv, $this->staff('responsable_financier'), $issuedOn);
        }

        return $inv->fresh();
    }

    private function ticket(string $openedUtc, ?string $resolvedUtc, array $attrs = [], array $techs = []): Ticket
    {
        $t = app(TicketService::class)->create(['client_id' => $this->client()->id, 'domain' => 'electricite', 'type' => 'depannage', 'priority' => 'normal', 'title' => 'Panne', 'description' => 'x']);
        $t->forceFill(['created_at' => $openedUtc, 'resolved_at' => $resolvedUtc, 'status' => $resolvedUtc ? 'resolved' : 'new', ...$attrs])->saveQuietly();
        $t->technicians()->sync($techs);

        return $t->fresh();
    }

    public function test_revenue_is_the_sum_of_issued_invoices_of_the_period_with_comparisons(): void
    {
        $a = $this->invoice('2027-01-15', 1000);
        $b = $this->invoice('2027-03-10', 500, 'informatique');
        $this->invoice('2027-03-20', 9999, issue: false);          // brouillon : exclu
        $this->invoice('2027-04-01', 7000);                         // hors période
        $this->invoice('2026-02-10', 750);                          // même période N-1
        ExchangeRate::query()->create(['rate_date' => '2027-01-01', 'currency' => 'CDF', 'rate' => 2800]);
        $this->invoice('2027-02-01', 300000, currency: 'CDF');     // autre devise, jamais convertie

        $r = $this->bi->revenue($this->f);
        $expected = (float) $a->subtotal - (float) $a->discount_total + (float) $b->subtotal - (float) $b->discount_total;
        $this->assertEqualsWithDelta($expected, $r['USD']['ht'], 0.01);
        $this->assertSame(app(FinanceReports::class)->revenue('2027-01-01', '2027-03-31')['USD']['ht'], $r['USD']['ht']);
        $this->assertSame(2, $r['USD']['count']);
        $this->assertEqualsWithDelta(1000, $r['USD']['months']['2027-01'], 0.01);
        $this->assertEqualsWithDelta(0, $r['USD']['months']['2027-02'], 0.01);
        $this->assertEqualsWithDelta(500, $r['USD']['domains']['informatique'], 0.01);
        $this->assertEqualsWithDelta(750, $r['USD']['last_year'], 0.01);
        $this->assertEqualsWithDelta(100.0, $r['USD']['trend_last_year'], 0.01);
        $this->assertArrayHasKey('CDF', $r);

        $solar = $this->bi->revenue([...$this->f, 'domain' => 'solaire', 'currency' => 'USD']);
        $this->assertEqualsWithDelta(1000, $solar['USD']['ht'], 0.01);
        $this->assertArrayNotHasKey('CDF', $solar);
    }

    public function test_receivables_and_stock_match_the_source_modules(): void
    {
        $this->invoice('2026-11-01', 400);
        $this->invoice('2027-03-25', 200);
        $this->assertEquals(app(FinanceReports::class)->aging('2027-03-31'), $this->bi->receivables($this->f));
        $totals = $this->bi->receivables($this->f)['totals']['USD'];
        $this->assertGreaterThan(0, $totals['90+']);

        $loc = Warehouse::query()->create(['code' => 'KAL', 'name' => 'Dépôt'])->locations()->create(['code' => 'A1', 'is_default' => true]);
        $low = StockItem::query()->create(['sku' => 'BAT', 'name' => 'Batterie', 'category' => 'solaire', 'min_qty' => 5]);
        $ok = StockItem::query()->create(['sku' => 'CAB', 'name' => 'Câble', 'category' => 'electricite', 'min_qty' => 1]);
        $sk = $this->staff('gestionnaire_stock');
        Carbon::setTestNow('2027-03-01 10:00:00');
        app(StockService::class)->receive($low, $loc, 2, 150, 'initial', null, $sk);
        app(StockService::class)->receive($ok, $loc, 10, 3, 'initial', null, $sk);
        Carbon::setTestNow('2027-04-02 10:00:00');

        $s = $this->bi->stock($this->f);
        $this->assertSame(app(StockService::class)->valuation(Carbon::parse('2027-03-31', config('elecinfo.timezone')))['total_usd'], $s['total_usd']);
        $this->assertEqualsWithDelta(330, $s['total_usd'], 0.01);
        $this->assertSame(['BAT'], array_column($s['low'], 'sku'));
    }

    public function test_conversion_follows_the_cohort_of_requests(): void
    {
        $at = Carbon::parse('2027-02-10 09:00:00');
        $req = function (string $domain = 'solaire') use ($at) {
            $r = QuoteRequest::query()->create(['reference' => Sequence::next('quote_request', 'DMD'), 'client_id' => $this->client()->id, 'domain' => $domain, 'description' => 'x']);
            $r->forceFill(['created_at' => $at])->saveQuietly();

            return $r;
        };
        $quote = fn (QuoteRequest $r, string $status, ?string $sent = '2027-02-12') => Quote::query()->create(['group_uuid' => (string) Str::uuid(), 'client_id' => $r->client_id, 'quote_request_id' => $r->id, 'title' => 'x', 'status' => $status, 'sent_at' => $sent]);

        $r1 = $req();
        $quote($r1, 'accepted');
        $quote($r1, 'superseded');                       // deux versions : une seule demande comptée
        $r2 = $req();
        $quote($r2, 'refused');
        $r3 = $req('informatique');
        $quote($r3, 'draft', null);                      // devis non envoyé
        $req();                                          // sans devis

        $c = $this->bi->conversion($this->f);
        $this->assertSame(['requests' => 4, 'quoted' => 2, 'won' => 1], array_intersect_key($c, array_flip(['requests', 'quoted', 'won'])));
        $this->assertSame(50.0, $c['rate_quoted']);
        $this->assertSame(50.0, $c['rate_won']);
        $this->assertSame(25.0, $c['rate_overall']);
        $this->assertSame(1, $this->bi->conversion([...$this->f, 'domain' => 'informatique'])['requests']);
    }

    public function test_interventions_delays_team_performance_and_satisfaction(): void
    {
        $tech1 = $this->staff('technicien', ['name' => 'Technicien A']);
        $tech2 = $this->staff('technicien', ['name' => 'Technicien B']);
        // 10 h, dans les délais ; 30 h, hors délai ; une non résolue.
        $this->ticket('2027-02-01 08:00:00', '2027-02-01 18:00:00', ['due_at' => '2027-02-02 08:00:00', 'satisfaction_rating' => 5, 'rated_at' => '2027-02-03 10:00:00'], [$tech1->id]);
        $this->ticket('2027-03-01 08:00:00', '2027-03-02 14:00:00', ['due_at' => '2027-03-02 08:00:00', 'satisfaction_rating' => 3, 'rated_at' => '2027-03-05 10:00:00'], [$tech1->id, $tech2->id]);
        $this->ticket('2027-03-20 08:00:00', null);
        $this->ticket('2026-12-01 08:00:00', '2026-12-01 12:00:00', ['satisfaction_rating' => 4, 'rated_at' => '2026-12-02 10:00:00'], [$tech2->id]); // période précédente

        $i = $this->bi->interventions($this->f);
        $this->assertSame(3, $i['opened']);
        $this->assertSame(2, $i['resolved']);
        $this->assertSame(20.0, $i['avg_hours']);
        $this->assertSame(4.0, $i['avg_hours_previous']);
        $this->assertSame(50.0, $i['sla']);
        $this->assertSame(1, $i['months']['opened']['2027-02']);
        $this->assertSame(1, $i['months']['resolved']['2027-03']);

        $teams = collect($this->bi->teams($this->f))->keyBy('name');
        $this->assertSame(2, $teams['Technicien A']['resolved']);
        $this->assertSame(50.0, $teams['Technicien A']['sla']);
        $this->assertSame(4.0, $teams['Technicien A']['rating']);
        $this->assertSame(1, $teams['Technicien B']['resolved']);

        $s = $this->bi->satisfaction($this->f);
        $this->assertSame(2, $s['count']);
        $this->assertSame(4.0, $s['average']);
        $this->assertSame(4.0, $s['previous']);
        $this->assertSame(1, $s['distribution'][5]);
        $this->assertSame(3.0, $s['months']['2027-03']);
        $this->assertNull($s['months']['2027-01']);
    }

    public function test_client_rates_a_finished_intervention_once_from_the_portal(): void
    {
        $client = $this->client();
        $user = User::factory()->create(['is_staff' => false, 'is_active' => true, 'client_id' => $client->id, 'email_verified_at' => now()]);
        $t = app(TicketService::class)->create(['client_id' => $client->id, 'domain' => 'electricite', 'type' => 'depannage', 'priority' => 'normal', 'title' => 'Panne', 'description' => 'x']);
        $url = "/fr/espace-client/interventions/{$t->id}/evaluation";

        $this->actingAs($user)->post($url, ['rating' => 5])->assertForbidden(); // pas encore résolue
        $t->forceFill(['status' => 'resolved', 'resolved_at' => now()])->saveQuietly();
        $this->get("/fr/espace-client/interventions/{$t->id}")->assertOk()->assertSee('Évaluer cette intervention');
        $this->post($url, ['rating' => 9])->assertSessionHasErrors('rating');
        $this->post($url, ['rating' => 4, 'comment' => 'Équipe ponctuelle'])->assertRedirect();
        $this->assertSame(4, (int) $t->fresh()->satisfaction_rating);
        $this->assertNotNull($t->fresh()->rated_at);
        $this->post($url, ['rating' => 1])->assertForbidden(); // une seule évaluation
        $this->get("/fr/espace-client/interventions/{$t->id}")->assertSee('Votre évaluation');

        $other = User::factory()->create(['is_staff' => false, 'is_active' => true, 'client_id' => $this->client()->id, 'email_verified_at' => now()]);
        $this->flushSession();
        $this->actingAs($other)->post($url, ['rating' => 1])->assertNotFound();
    }
}
