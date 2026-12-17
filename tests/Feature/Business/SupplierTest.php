<?php

namespace Tests\Feature\Business;

use App\Models\AuditLog;
use App\Models\ExchangeRate;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\SourcingRequest;
use App\Models\Supplier;
use App\Models\SupplierDocument;
use App\Models\ThirdPartyContract;
use App\Notifications\StaffAlert;
use App\Services\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Notification::fake();
    }

    private function order(Supplier $s, array $attrs): PurchaseOrder
    {
        return PurchaseOrder::query()->create(['supplier_id' => $s->id, 'status' => 'received', 'currency' => 'USD', 'total' => 100, 'issued_at' => now(), ...$attrs]);
    }

    public function test_search_by_name_or_product_category(): void
    {
        Supplier::query()->create(['name' => 'Kin Solaire', 'categories' => ['solaire']]);
        Supplier::query()->create(['name' => 'Réseaux Plus', 'categories' => ['informatique']]);
        $this->assertSame(['Kin Solaire'], Supplier::query()->search('solaire')->pluck('name')->all());
        $this->assertSame(['Réseaux Plus'], Supplier::query()->search('réseaux')->pluck('name')->all());
        $this->assertSame(['Réseaux Plus'], Supplier::query()->search('informatique')->pluck('name')->all());
    }

    public function test_purchased_total_per_period_in_usd(): void
    {
        $s = Supplier::query()->create(['name' => 'F']);
        $this->order($s, ['total' => 500, 'issued_at' => '2026-03-10 10:00:00']);
        $this->order($s, ['total' => 280000, 'currency' => 'CDF', 'exchange_rate' => 2800, 'issued_at' => '2026-03-20 10:00:00']); // 100 USD
        $this->order($s, ['total' => 999, 'status' => 'cancelled', 'issued_at' => '2026-03-15 10:00:00']);
        $this->order($s, ['total' => 50, 'issued_at' => '2026-05-01 10:00:00']);

        $p = app(SupplierService::class)->purchased($s, Carbon::parse('2026-03-01'), Carbon::parse('2026-03-31'));
        $this->assertSame(2, $p['orders']);
        $this->assertSame(600.0, $p['total_usd']);
    }

    public function test_on_time_delivery_rate(): void
    {
        $s = Supplier::query()->create(['name' => 'F']);
        $this->order($s, ['issued_at' => '2026-03-01 08:00:00', 'expected_on' => '2026-03-10', 'received_at' => '2026-03-09 12:00:00']);
        $this->order($s, ['issued_at' => '2026-03-01 08:00:00', 'expected_on' => '2026-03-10', 'received_at' => '2026-03-10 17:00:00']); // le jour même : à l'heure
        $this->order($s, ['issued_at' => '2026-03-01 08:00:00', 'expected_on' => '2026-03-10', 'received_at' => '2026-03-14 09:00:00']);
        $this->order($s, ['issued_at' => '2026-03-01 08:00:00', 'expected_on' => null, 'received_at' => '2026-03-14 09:00:00']); // non mesurée

        $d = app(SupplierService::class)->delivery($s);
        $this->assertSame(3, $d['measured']);
        $this->assertSame(2, $d['on_time']);
        $this->assertSame(66.7, $d['rate']);
        $this->assertSame(9.0, $d['avg_promised_days']);
        $this->assertSame(10.0, $d['avg_real_days']); // (8 + 9 + 13) / 3
    }

    public function test_rating_average_and_one_rating_per_order(): void
    {
        $buyer = $this->staff('gestionnaire_stock');
        $s = Supplier::query()->create(['name' => 'F']);
        $po = $this->order($s, []);
        $svc = app(SupplierService::class);
        $svc->rate($s, ['purchase_order_id' => $po->id, 'quality' => 5, 'delay' => 3, 'price' => 4], $buyer);
        $svc->rate($s, ['quality' => 3, 'delay' => 3, 'price' => 3], $buyer);
        $r = $svc->averageRating($s);
        $this->assertSame(2, $r['count']);
        $this->assertSame(4.0, $r['quality']);
        $this->assertSame(3.5, $r['overall']);

        $this->expectException(ValidationException::class);
        $svc->rate($s, ['purchase_order_id' => $po->id, 'quality' => 1, 'delay' => 1, 'price' => 1], $buyer);
    }

    public function test_offers_comparison_and_justified_choice(): void
    {
        ExchangeRate::query()->create(['currency' => 'CDF', 'rate' => 2800, 'rate_date' => today()]);
        $buyer = $this->staff('gestionnaire_stock');
        $a = Supplier::query()->create(['name' => 'A']);
        $b = Supplier::query()->create(['name' => 'B']);
        $svc = app(SupplierService::class);
        $r = $svc->openSourcing(['title' => '10 batteries 200 Ah'], $buyer);
        $this->assertMatchesRegularExpression('/^CONS-\d{4}-0001$/', $r->reference);
        $cheap = $r->offers()->create(['supplier_id' => $a->id, 'amount' => 2_660_000, 'currency' => 'CDF', 'lead_time_days' => 20, 'warranty_months' => 12]); // 950 USD
        $fast = $r->offers()->create(['supplier_id' => $b->id, 'amount' => 1000, 'currency' => 'USD', 'lead_time_days' => 5, 'warranty_months' => 24]);

        $rows = $svc->compare($r);
        $this->assertSame($cheap->id, $rows[0]['offer']->id);
        $this->assertSame(950.0, $rows[0]['amount_usd']);
        $this->assertTrue($rows[0]['best_price']);
        $this->assertTrue($rows[1]['fastest']);
        $this->assertTrue($rows[1]['best_warranty']);

        try {
            $svc->selectOffer($r, $fast, $buyer);
            $this->fail('Offre plus chère retenue sans justification.');
        } catch (ValidationException) {
        }
        $svc->selectOffer($r, $fast, $buyer, 'Délai chantier impératif');
        $this->assertSame('decided', $r->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('event', 'sourcing.decided')->exists());
    }

    public function test_contract_and_document_deadlines_alert_once(): void
    {
        $this->travelTo(Carbon::parse('2026-06-01 09:00', config('elecinfo.timezone')));
        $manager = $this->staff('gestionnaire_stock');
        $s = Supplier::query()->create(['name' => 'Kin Solaire']);
        // Fin le 15/07, préavis 30 j → décision avant le 15/06 ; alerte 30 j avant → dès le 16/05.
        $c = $s->contracts()->create(['title' => 'Distribution', 'starts_on' => '2025-07-15', 'ends_on' => '2026-07-15', 'notice_days' => 30, 'alert_days' => 30]);
        $s->contracts()->create(['title' => 'Lointain', 'starts_on' => '2026-01-01', 'ends_on' => '2027-12-31']);
        SupplierDocument::query()->create(['supplier_id' => $s->id, 'type' => 'attestation_fiscale', 'expires_on' => '2026-05-20']);
        SupplierDocument::query()->create(['supplier_id' => $s->id, 'type' => 'rccm']);

        $svc = app(SupplierService::class);
        $this->assertSame(['contracts' => 1, 'documents' => 1], $svc->alertDeadlines());
        $this->assertSame(['contracts' => 0, 'documents' => 0], $svc->alertDeadlines());
        Notification::assertSentTo($manager, StaffAlert::class, fn (StaffAlert $n) => str_contains($n->title, 'Échéance de contrat'));
        Notification::assertSentTo($manager, StaffAlert::class, fn (StaffAlert $n) => str_contains($n->title, 'expiré'));
        $this->assertSame(1, $s->adminDocuments()->expired()->count());

        // Avenant : nouvelle échéance, nouvelle alerte le moment venu.
        $c->update(['ends_on' => '2027-07-15']);
        $this->assertNull($c->fresh()->alerted_on);
        $this->assertSame('En cours', $c->fresh()->status());
        $this->assertInstanceOf(ThirdPartyContract::class, $c);
    }

    public function test_administrative_document_is_stored_in_restricted_ged(): void
    {
        Storage::fake('local');
        $manager = $this->staff('gestionnaire_stock');
        $s = Supplier::query()->create(['name' => 'F']);
        $d = app(SupplierService::class)->addDocument($s, ['type' => 'nif', 'reference' => 'A123', 'expires_on' => '2027-01-01'], UploadedFile::fake()->createWithContent('nif.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF"), $manager);
        $this->assertSame('administratif', $d->document->category);
        $this->assertTrue($d->document->documentable->is($s));
    }

    public function test_partner_display_authorization_is_traced(): void
    {
        $p = Partner::query()->create(['name' => 'Partenaire X', 'kind' => 'partner', 'is_visible' => true]);
        $this->assertSame(0, Partner::query()->displayable()->count()); // visible demandé, mais pas d'autorisation
        $p->update(['display_authorized_at' => '2026-12-01', 'authorization_reference' => 'Courrier du 01/12/2026']);
        $this->assertSame(1, Partner::query()->displayable()->count());
        $this->assertSame(2, AuditLog::query()->where('event', 'partner.authorization')->count());
        $this->assertSame('Autorisé et affiché', $p->fresh()->authorizationStatus());
        $this->assertInstanceOf(SourcingRequest::class, new SourcingRequest);
    }
}
