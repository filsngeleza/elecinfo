<?php

namespace Tests\Feature\Business;

use App\Models\ExchangeRate;
use App\Models\PriceItem;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\StockItem;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Ticket;
use App\Models\TicketMaterial;
use App\Models\Warehouse;
use App\Notifications\StaffAlert;
use App\Services\PurchaseService;
use App\Services\StockCountService;
use App\Services\StockService;
use App\Services\TechnicianService;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

class StockTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    private StockLocation $main;

    private StockLocation $van;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Notification::fake();
        $w = Warehouse::query()->create(['code' => 'KAL', 'name' => 'Dépôt Kalamu']);
        $this->main = $w->locations()->create(['code' => 'A1', 'is_default' => true]);
        $this->van = Warehouse::query()->create(['code' => 'VEH', 'name' => 'Véhicule'])->locations()->create(['code' => 'V1']);
    }

    private function item(array $attrs = []): StockItem
    {
        return StockItem::query()->create(['sku' => 'ART-'.uniqid(), 'name' => 'Batterie 200 Ah', 'category' => 'solaire', ...$attrs]);
    }

    private function project(): Project
    {
        return Project::query()->create(['code' => 'PRJ-'.uniqid(), 'type' => 'photovoltaique', 'title' => 'Installation solaire', 'client_id' => $this->client()->id]);
    }

    public function test_weighted_average_cost_and_available_quantity(): void
    {
        $svc = app(StockService::class);
        $item = $this->item();
        $svc->receive($item, $this->main, 10, 100, 'purchase');
        $svc->receive($item, $this->main, 10, 130, 'purchase');
        $item->refresh();
        $this->assertSame(115.0, (float) $item->avg_cost); // (10×100 + 10×130) / 20

        $svc->reserve($item, 5, $this->project());
        $this->assertSame(20.0, $item->physical());
        $this->assertSame(15.0, $item->available()); // physique − réservations

        // Sortie au CMP, sans changer le CMP.
        $mv = $svc->issue($item, $this->main, 2, 'sale', null, null, [], 'Vente comptoir n° 12');
        $this->assertSame(115.0, (float) $mv->unit_cost);
        $this->assertSame(115.0, (float) $item->fresh()->avg_cost);
    }

    public function test_no_exit_without_reason_or_beyond_available(): void
    {
        $svc = app(StockService::class);
        $item = $this->item();
        $svc->receive($item, $this->main, 5, 10, 'purchase');

        foreach ([['other', null, null], ['project', null, null], ['sale', null, '']] as [$reason, $source, $notes]) {
            try {
                $svc->issue($item, $this->main, 1, $reason, $source, null, [], $notes);
                $this->fail("Sortie « $reason » acceptée sans justification.");
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }

        // Le matériel réservé pour un projet n'est plus disponible pour une vente, mais reste disponible pour ce projet.
        $project = $this->project();
        $svc->reserve($item, 4, $project);
        try {
            $svc->issue($item, $this->main, 2, 'sale', null, null, [], 'Vente');
            $this->fail('Vente de matériel réservé acceptée.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('réservée', collect($e->errors())->flatten()->first());
        }
        $svc->issue($item, $this->main, 3, 'project', $project);
        $r = $item->reservations()->first();
        $this->assertSame(3.0, (float) $r->consumed);
        $this->assertSame('active', $r->status);
        $this->assertSame(2.0, $item->physical());
        $this->assertSame(1.0, $item->available());

        $this->expectException(LogicException::class);
        StockMovement::query()->first()->update(['quantity' => 99]);
    }

    public function test_transfer_is_traced_out_and_in(): void
    {
        $svc = app(StockService::class);
        $item = $this->item();
        $svc->receive($item, $this->main, 8, 50, 'purchase');
        [$out, $in] = $svc->transfer($item, $this->main, $this->van, 3);
        $this->assertSame('out', $out->direction);
        $this->assertSame('in', $in->direction);
        $this->assertSame($out->transfer_group, $in->transfer_group);
        $this->assertSame(5.0, $item->physical($this->main->id));
        $this->assertSame(3.0, $item->physical($this->van->id));
        $this->assertSame(8.0, $item->physical());
        $this->assertSame(50.0, (float) $item->fresh()->avg_cost);
    }

    public function test_serial_numbers_are_unique_and_required(): void
    {
        $svc = app(StockService::class);
        $item = $this->item(['serial_tracked' => true, 'name' => 'Onduleur 5 kVA']);
        try {
            $svc->receive($item, $this->main, 2, 800, 'purchase', null, null, ['SN-1']);
            $this->fail('Réception sans tous les numéros de série.');
        } catch (ValidationException) {
        }
        $svc->receive($item, $this->main, 2, 800, 'purchase', null, null, ['SN-1', 'SN-2']);
        try {
            $svc->receive($this->item(['serial_tracked' => true]), $this->main, 1, 800, 'purchase', null, null, ['SN-1']);
            $this->fail('Numéro de série en double accepté.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('existe déjà', collect($e->errors())->flatten()->first());
        }
        try {
            $svc->issue($item, $this->main, 1, 'sale', null, null, ['SN-9'], 'Vente');
            $this->fail('Sortie d\'un numéro inconnu.');
        } catch (ValidationException) {
        }
        $svc->issue($item, $this->main, 1, 'sale', null, null, ['SN-2'], 'Vente');
        $this->assertSame('out', $item->serials()->where('serial', 'SN-2')->value('status'));
    }

    public function test_low_stock_alert_same_day_and_reorder_suggestion(): void
    {
        $manager = $this->staff('gestionnaire_stock');
        $supplier = Supplier::query()->create(['name' => 'Fournisseur test']);
        $item = $this->item(['min_qty' => 5, 'reorder_qty' => 20]);
        $item->suppliers()->attach($supplier->id, ['unit_price' => 90, 'preferred' => true]);
        $svc = app(StockService::class);
        $svc->receive($item, $this->main, 8, 90, 'purchase');
        Notification::assertNothingSentTo($manager);

        $svc->issue($item, $this->main, 4, 'sale', null, null, [], 'Vente');
        Notification::assertSentTo($manager, StaffAlert::class, fn (StaffAlert $n) => str_contains($n->title, 'sous le seuil'));
        $this->assertTrue($item->fresh()->low_stock_alerted_on->isToday());
        $svc->issue($item, $this->main, 1, 'sale', null, null, [], 'Vente');
        Notification::assertSentToTimes($manager, StaffAlert::class, 1); // une fois par jour

        $rows = $svc->reorderSuggestions();
        $this->assertCount(1, $rows);
        $this->assertSame(20.0, $rows[0]['suggested']);
        $this->assertSame($supplier->id, $rows[0]['supplier']->id);

        // Déjà commandé : plus de suggestion.
        $po = PurchaseOrder::query()->create(['supplier_id' => $supplier->id]);
        $po->items()->create(['stock_item_id' => $item->id, 'description' => 'x', 'quantity' => 20, 'unit_price' => 90]);
        $this->assertCount(0, $svc->reorderSuggestions());
    }

    public function test_purchase_request_approval_order_and_partial_receipt(): void
    {
        $requester = $this->staff('chef_projet');
        $approver = $this->staff('responsable_financier');
        $storekeeper = $this->staff('gestionnaire_stock');
        $supplier = Supplier::query()->create(['name' => 'Solaire Import', 'currency' => 'USD', 'lead_time_days' => 10]);
        $item = $this->item();
        $item->suppliers()->attach($supplier->id, ['unit_price' => 150]);

        $svc = app(PurchaseService::class);
        $req = PurchaseRequest::query()->create(['reference' => $svc->newRequestReference(), 'requested_by' => $requester->id, 'reason' => 'Chantier']);
        $req->items()->create(['stock_item_id' => $item->id, 'description' => 'Batterie 200 Ah', 'quantity' => 10]);
        $svc->submit($req, $requester);

        try {
            $svc->decide($req, true, $requester);
            $this->fail('Auto-validation acceptée.');
        } catch (ValidationException) {
        }
        try {
            $svc->toOrder($req, $supplier);
            $this->fail('Commande d\'une demande non validée.');
        } catch (ValidationException) {
        }
        $svc->decide($req, true, $approver);
        $po = $svc->toOrder($req->fresh(), $supplier, $storekeeper);
        $this->assertSame('ordered', $req->fresh()->status);
        $this->assertSame(1500.0, (float) $po->total);

        $svc->issue($po, $storekeeper);
        $this->assertMatchesRegularExpression('/^BC-\d{4}-0001$/', $po->number);
        $this->assertStringStartsWith('%PDF', $svc->pdf($po));

        $line = $po->items()->first();
        $svc->receive($po, [$line->id => ['quantity' => 6, 'rejected' => 1, 'reason' => 'Boîtier cabossé']], $this->main, $storekeeper, 'BL-F-778');
        $this->assertSame('partially_received', $po->fresh()->status);
        $this->assertSame(4.0, $line->fresh()->remaining()); // reliquat ouvert, le refusé reste à livrer
        $this->assertSame(6.0, $item->physical());

        try {
            $svc->receive($po, [$line->id => ['quantity' => 5]], $this->main, $storekeeper);
            $this->fail('Réception au-delà du reliquat.');
        } catch (ValidationException) {
        }
        $svc->receive($po->fresh(), [$line->id => ['quantity' => 4]], $this->main, $storekeeper);
        $this->assertSame('received', $po->fresh()->status);
        $this->assertSame(150.0, (float) $item->fresh()->avg_cost);
    }

    public function test_cdf_purchase_is_valued_in_usd_at_the_frozen_rate(): void
    {
        ExchangeRate::query()->create(['currency' => 'CDF', 'rate' => 2800, 'rate_date' => today()]);
        $storekeeper = $this->staff('gestionnaire_stock');
        $item = $this->item();
        $po = PurchaseOrder::query()->create(['supplier_id' => Supplier::query()->create(['name' => 'Local', 'currency' => 'CDF'])->id, 'currency' => 'CDF']);
        $line = $po->items()->create(['stock_item_id' => $item->id, 'description' => 'Câble', 'quantity' => 2, 'unit_price' => 28000]);
        $svc = app(PurchaseService::class);
        $svc->issue($po, $storekeeper);
        $svc->receive($po->fresh(), [$line->id => ['quantity' => 2]], $this->main, $storekeeper);
        $this->assertSame(10.0, (float) $item->fresh()->avg_cost);
    }

    public function test_inventory_gaps_are_validated_by_someone_else_and_traced(): void
    {
        $counter = $this->staff('gestionnaire_stock');
        $validator = $this->staff('responsable_financier');
        $item = $this->item();
        app(StockService::class)->receive($item, $this->main, 10, 20, 'purchase');

        $svc = app(StockCountService::class);
        $count = $svc->open($this->main, $counter);
        $line = $count->lines()->where('stock_item_id', $item->id)->firstOrFail();
        $this->assertSame(10.0, (float) $line->expected_qty);
        $line->update(['counted_qty' => 8, 'note' => 'Deux unités introuvables']);

        try {
            $svc->validate($count, $counter);
            $this->fail('Le compteur a validé son propre inventaire.');
        } catch (ValidationException) {
        }
        $this->assertSame(1, $svc->validate($count->fresh(), $validator));
        $this->assertSame(8.0, $item->physical());
        $adj = StockMovement::query()->where('reason', 'inventory')->firstOrFail();
        $this->assertSame('out', $adj->direction);
        $this->assertSame(2.0, (float) $adj->quantity);
        $this->assertSame($validator->id, $adj->user_id);
    }

    public function test_valuation_at_a_date_in_usd_and_cdf(): void
    {
        ExchangeRate::query()->create(['currency' => 'CDF', 'rate' => 2800, 'rate_date' => '2026-11-01']);
        $svc = app(StockService::class);
        $item = $this->item();
        $this->travelTo(Carbon::parse('2026-11-10 10:00', config('elecinfo.timezone')));
        $svc->receive($item, $this->main, 10, 100, 'purchase');
        $this->travelTo(Carbon::parse('2026-11-20 10:00', config('elecinfo.timezone')));
        $svc->receive($item, $this->main, 10, 200, 'purchase');
        $svc->issue($item, $this->main, 5, 'sale', null, null, [], 'Vente');

        $v1 = $svc->valuation(Carbon::parse('2026-11-15'));
        $this->assertSame(1000.0, $v1['total_usd']);
        $this->assertSame(2800000.0, $v1['total_cdf']);
        $v2 = $svc->valuation(Carbon::parse('2026-11-20'));
        $this->assertSame(2250.0, $v2['total_usd']); // 15 × 150
    }

    public function test_validated_ticket_material_leaves_stock(): void
    {
        $price = PriceItem::query()->create(['code' => 'BAT200', 'domain' => 'solaire', 'name' => 'Batterie 200 Ah', 'unit_price' => 250]);
        $item = $this->item(['price_item_id' => $price->id]);
        app(StockService::class)->receive($item, $this->main, 3, 180, 'purchase');
        $tech = $this->staff('technicien');
        $rt = $this->staff('responsable_technique');
        $ticket = app(TicketService::class)->create(['client_id' => $this->client()->id, 'domain' => 'solaire', 'type' => 'depannage', 'priority' => 'normal', 'title' => 'Batterie HS', 'description' => 'x']);
        $ticket->technicians()->attach($tech->id);

        $m = app(TechnicianService::class)->declareMaterial($tech, $ticket, ['price_item_id' => $price->id, 'quantity' => 1]);
        app(TechnicianService::class)->validateMaterial($m, $rt);
        $m->refresh();
        $this->assertSame($item->id, $m->stock_item_id);
        $this->assertNotNull($m->stock_movement_id);
        $this->assertSame(2.0, $item->physical());
        $mv = StockMovement::query()->find($m->stock_movement_id);
        $this->assertSame('ticket', $mv->reason);
        $this->assertTrue($mv->source->is($ticket));

        // Stock insuffisant : la validation passe, le gestionnaire est prévenu.
        $manager = $this->staff('gestionnaire_stock');
        $m2 = app(TechnicianService::class)->declareMaterial($tech, $ticket, ['price_item_id' => $price->id, 'quantity' => 9]);
        app(TechnicianService::class)->validateMaterial($m2, $rt);
        $this->assertSame('validated', $m2->fresh()->status);
        $this->assertNull($m2->fresh()->stock_movement_id);
        Notification::assertSentTo($manager, StaffAlert::class, fn (StaffAlert $n) => str_contains($n->title, 'régulariser'));
        $this->assertInstanceOf(TicketMaterial::class, $m2);
        $this->assertInstanceOf(Ticket::class, $ticket);
    }

    public function test_item_qr_scan_opens_the_item_for_authorized_staff_only(): void
    {
        $item = $this->item();
        $url = route('stock.scan', $item->qr_token);
        $this->get($url)->assertRedirect();
        $this->actingAs($this->staff('commercial'))->get($url)->assertForbidden();
        $this->actingAs($this->staff('gestionnaire_stock'))->get($url)->assertRedirect('/admin/stock-items/'.$item->id);
    }
}
