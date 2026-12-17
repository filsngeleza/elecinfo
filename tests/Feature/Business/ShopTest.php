<?php

namespace Tests\Feature\Business;

use App\Models\Cart;
use App\Models\DeliveryZone;
use App\Models\DiscountCode;
use App\Models\Invoice;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductWarranty;
use App\Models\ShopOrder;
use App\Models\StockItem;
use App\Models\StockLocation;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PaymentService;
use App\Services\ShopOrderService;
use App\Services\ShopPricing;
use App\Services\ShopSearch;
use App\Services\ShopService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

class ShopTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    private ShopService $shop;

    private ShopOrderService $orders;

    private StockLocation $loc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Notification::fake();
        $this->shop = app(ShopService::class);
        $this->orders = app(ShopOrderService::class);
        $this->loc = Warehouse::query()->create(['code' => 'KAL', 'name' => 'Dépôt'])->locations()->create(['code' => 'A1', 'is_default' => true]);
    }

    private function product(array $attrs = [], float $stock = 0): Product
    {
        $name = $attrs['name'] ?? 'Batterie lithium 200 Ah 12 V';
        unset($attrs['name']);
        $p = Product::query()->create([
            'sku' => 'P-'.uniqid(), 'category' => 'solaire', 'name' => ['fr' => $name, 'en' => $name], 'slug' => ['fr' => 'p-'.uniqid(), 'en' => 'p-'.uniqid()],
            'price' => 500, 'currency' => 'USD', 'show_price' => true, 'orderable' => true, 'status' => 'published', ...$attrs,
        ]);
        if ($stock > 0) {
            $item = StockItem::query()->create(['sku' => 'ART-'.uniqid(), 'name' => $name, 'category' => 'solaire', 'product_id' => $p->id]);
            app(StockService::class)->receive($item, $this->loc, $stock, 300, 'initial', null, $this->staff('gestionnaire_stock'));
        }

        return $p;
    }

    private function buyer(array $clientAttrs = [], array $userAttrs = []): User
    {
        $client = $this->client($clientAttrs);

        return User::factory()->create(['is_staff' => false, 'is_active' => true, 'client_id' => $client->id, 'phone' => '+243810000001', ...$userAttrs]);
    }

    private function order(User $buyer, Product $p, int $qty = 1, array $data = []): ShopOrder
    {
        $cart = $this->shop->cartFor($buyer, null, true);
        $this->shop->add($cart, $p, $qty);

        return $this->orders->checkout($cart, $buyer, ['fulfilment' => 'pickup', 'contact_phone' => '+243810000001', 'payment_method' => 'offline', ...$data]);
    }

    private function pay(ShopOrder $order): void
    {
        app(PaymentService::class)->record(['received_on' => today()->toDateString(), 'method' => 'mobile_money', 'amount' => (float) $order->invoice->balance, 'client_id' => $order->client_id],
            $this->staff('comptable'), $order->invoice);
    }

    public function test_search_tolerates_typos_and_finds_the_capacity(): void
    {
        $battery = $this->product(['features' => ['capacity_ah' => 200, 'voltage_v' => 12]]);
        $this->product(['name' => 'Panneau solaire 450 W monocristallin', 'features' => ['power_w' => 450]]);
        $this->product(['name' => 'Batterie gel 100 Ah', 'features' => ['capacity_ah' => 100]]);

        $ids = app(ShopSearch::class)->search('batrie 200ah');

        $this->assertSame($battery->id, $ids[0]);
        $this->assertNotContains(Product::query()->where('name->fr', 'like', 'Panneau%')->value('id'), $ids);
    }

    public function test_promotion_applies_only_between_its_dates(): void
    {
        $p = $this->product(['promo_price' => 420, 'promo_starts_at' => Carbon::parse('2027-01-10'), 'promo_ends_at' => Carbon::parse('2027-01-20')]);
        $pricing = app(ShopPricing::class);

        Carbon::setTestNow('2027-01-05');
        $this->assertSame(500.0, $pricing->priceFor($p)['price']);
        Carbon::setTestNow('2027-01-15');
        $this->assertSame(420.0, $pricing->priceFor($p)['price']);
        $this->assertTrue($pricing->priceFor($p)['promo']);
        Carbon::setTestNow('2027-01-21');
        $this->assertSame(500.0, $pricing->priceFor($p)['price']);
        Carbon::setTestNow();
    }

    public function test_discount_codes_give_clear_messages_and_respect_the_cap(): void
    {
        DiscountCode::query()->create(['code' => 'vieux', 'type' => 'percent', 'value' => 10, 'ends_at' => now()->subDay()]);
        DiscountCode::query()->create(['code' => 'EPUISE', 'type' => 'fixed', 'value' => 20, 'max_uses' => 1, 'uses' => 1]);
        DiscountCode::query()->create(['code' => 'GROS', 'type' => 'percent', 'value' => 10, 'min_order' => 1000]);
        $capped = DiscountCode::query()->create(['code' => 'DIX', 'type' => 'percent', 'value' => 10, 'max_discount' => 30]);

        $msg = function (string $code, float $subtotal) {
            try {
                $this->shop->checkCode($code, $subtotal);
            } catch (ValidationException $e) {
                return $e->errors()['code'][0];
            }

            return null;
        };
        $this->assertStringContainsString('a expiré le', $msg('VIEUX', 500));
        $this->assertStringContainsString('nombre maximal', $msg('epuise', 500));
        $this->assertStringContainsString('minimum d\'achat', $msg('GROS', 500));
        $this->assertStringContainsString('n\'existe pas', $msg('INCONNU', 500));
        $this->assertNull($msg('DIX', 500));
        $this->assertSame(30.0, $this->shop->discountAmount($capped, 500)); // 10 % de 500 = 50, plafonné à 30
    }

    public function test_cart_is_kept_30_days_and_guest_cart_joins_the_account_at_login(): void
    {
        $p = $this->product();
        $buyer = $this->buyer();
        $cart = $this->shop->cartFor($buyer, null, true);
        $this->shop->add($cart, $p, 2);

        $this->travel(29)->days();
        $this->assertSame(1, $this->shop->cartFor($buyer, null)->items()->count());
        $this->travel(2)->days();
        $this->assertSame(0, $this->shop->cartFor($buyer, null)->items()->count());

        $guest = $this->shop->cartFor(null, 'tok-guest', true);
        $this->shop->add($guest, $p, 3);
        $this->shop->mergeGuestCart($buyer, 'tok-guest');
        $this->assertSame(3, $this->shop->cartFor($buyer, null)->items()->first()->quantity);
        $this->assertNull(Cart::query()->where('token', 'tok-guest')->first());
    }

    public function test_a_product_without_displayed_usd_price_cannot_be_ordered_online(): void
    {
        $p = $this->product(['show_price' => false]);
        $this->assertFalse($p->orderable);
        $this->expectException(ValidationException::class);
        $this->shop->add($this->shop->cartFor($this->buyer(), null, true), $p, 1);
    }

    public function test_paid_order_reserves_stock_then_delivery_issues_it_with_a_warranty(): void
    {
        $p = $this->product(['warranty_months' => 24], stock: 5);
        $item = StockItem::query()->where('product_id', $p->id)->first();
        $zone = DeliveryZone::query()->create(['name' => 'Kalamu et environs', 'fee' => 10]);
        $order = $this->order($this->buyer(), $p, 2, ['fulfilment' => 'delivery', 'delivery_zone_id' => $zone->id, 'delivery_address' => '12, avenue de test']);

        $this->assertSame('awaiting_payment', $order->status);
        $this->assertSame(1010.0, (float) $order->total);
        $this->assertSame('issued', $order->invoice->status);
        $this->assertSame(1010.0, (float) $order->invoice->total);
        $this->assertSame(5.0, $item->available());

        $this->pay($order);
        $order->refresh();
        $this->assertSame('paid', $order->status);
        $this->assertSame(3.0, $item->fresh()->available());

        try {
            $this->orders->cancel($order, $this->staff('commercial'));
            $this->fail('Une commande payée ne doit pas s\'annuler.');
        } catch (ValidationException) {
        }

        $staff = $this->staff('commercial');
        $this->orders->transition($order, 'preparing', $staff);
        try {
            $this->orders->transition($order, 'ready', $staff); // commande à livrer, pas à retirer
            $this->fail('Transition incohérente acceptée.');
        } catch (ValidationException) {
        }
        $this->orders->transition($order, 'shipped', $staff);
        $this->orders->transition($order, 'delivered', $staff);

        $this->assertSame(3.0, $item->fresh()->physical());
        $this->assertSame(0, StockReservation::query()->where('status', 'active')->count());
        $w = ProductWarranty::query()->sole();
        $this->assertSame(today(config('elecinfo.timezone'))->addMonths(24)->toDateString(), $w->ends_on->toDateString());
        $this->assertStringStartsWith('%PDF', $this->orders->warrantyPdf($w));
        $this->assertStringStartsWith('%PDF', $this->orders->orderPdf($order));
    }

    public function test_cancelling_an_unpaid_order_credits_the_invoice_and_frees_the_code(): void
    {
        $code = DiscountCode::query()->create(['code' => 'UNE', 'type' => 'fixed', 'value' => 50, 'max_uses' => 1]);
        $buyer = $this->buyer();
        $order = $this->order($buyer, $this->product(), 1, ['code' => 'UNE']);
        $this->assertSame(450.0, (float) $order->total);
        $this->assertSame(1, $code->fresh()->uses);

        $this->orders->cancel($order, $this->staff('commercial'), 'Client injoignable');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(0.0, (float) $order->invoice->fresh()->balance);
        $this->assertSame(0, $code->fresh()->uses);
    }

    public function test_company_account_orders_wait_for_an_authorised_approver(): void
    {
        $buyer = $this->buyer(['requires_order_approval' => true]);
        $approver = User::factory()->create(['is_staff' => false, 'is_active' => true, 'client_id' => $buyer->client_id, 'can_approve_orders' => true]);
        $outsider = $this->buyer([], ['can_approve_orders' => true]);
        $order = $this->order($buyer, $this->product());

        $this->assertSame('pending_approval', $order->status);
        $this->assertNull($order->invoice_id);
        foreach ([$buyer, $outsider] as $wrong) {
            try {
                $this->orders->approve($order, $wrong);
                $this->fail('Validation par une personne non habilitée.');
            } catch (ValidationException) {
            }
        }

        $this->orders->approve($order, $approver);

        $order->refresh();
        $this->assertSame('awaiting_payment', $order->status);
        $this->assertNotNull($order->invoice_id);
        $this->assertSame($approver->id, $order->approved_by);

        // Un approbateur commande sans validation.
        $this->assertSame('awaiting_payment', $this->order($approver, $this->product())->status);
    }

    public function test_only_delivered_buyers_review_and_reviews_are_moderated(): void
    {
        $p = $this->product(stock: 2);
        $buyer = $this->buyer();
        $stranger = $this->buyer();
        $order = $this->order($buyer, $p);

        $this->assertNull($this->orders->canReview($buyer, $p)); // pas encore livré
        $this->pay($order);
        $staff = $this->staff('responsable_commercial');
        foreach (['preparing', 'ready', 'delivered'] as $to) {
            $this->orders->transition($order->fresh(), $to, $staff);
        }
        $this->assertNull($this->orders->canReview($stranger, $p));

        $review = $this->orders->review($buyer, $p, ['rating' => 5, 'body' => 'Bonne autonomie.']);
        $this->assertSame(0, ProductReview::query()->published()->count());
        try {
            $this->orders->moderate($review, true, $this->staff('technicien'));
            $this->fail('Modération sans droit.');
        } catch (ValidationException) {
        }
        $this->orders->moderate($review, true, $staff);
        $this->assertSame(1, ProductReview::query()->published()->count());
        $this->assertNull($this->orders->canReview($buyer, $p)); // un seul avis par produit
    }

    public function test_accepted_return_credits_the_original_invoice_and_restocks(): void
    {
        $p = $this->product(stock: 4);
        $item = StockItem::query()->where('product_id', $p->id)->first();
        $buyer = $this->buyer();
        $order = $this->order($buyer, $p, 2);
        $this->pay($order);
        $staff = $this->staff('responsable_commercial');
        foreach (['preparing', 'ready', 'delivered'] as $to) {
            $this->orders->transition($order->fresh(), $to, $staff);
        }
        $order->refresh()->load('items');

        try {
            $this->orders->requestReturn($order, $buyer, [$order->items[0]->id => 3], 'Trop');
            $this->fail('Retour supérieur à la quantité livrée.');
        } catch (ValidationException) {
        }
        $r = $this->orders->requestReturn($order, $buyer, [$order->items[0]->id => 1], 'Ne correspond pas au besoin');
        $this->orders->decideReturn($r, true, $staff);

        $r->refresh();
        $credit = Invoice::query()->find($r->credit_note_id);
        $this->assertSame('accepted', $r->status);
        $this->assertSame('credit_note', $credit->type);
        $this->assertSame($order->invoice_id, $credit->invoice_id);
        $this->assertSame(500.0, (float) $r->amount);
        $this->assertSame(3.0, $item->fresh()->physical());
    }

    public function test_negotiated_price_for_a_client_or_its_segment(): void
    {
        $p = $this->product();
        $other = $this->product(['price' => 200]);
        $hotel = $this->client(['segment' => 'Hôtel']);
        $ngo = $this->client(['segment' => 'ONG']);
        $list = PriceList::query()->create(['name' => 'Contrat Hôtel X', 'client_id' => $hotel->id]);
        $list->items()->create(['product_id' => $p->id, 'price' => 450]);
        PriceList::query()->create(['name' => 'ONG', 'segment' => 'ONG', 'discount_pct' => 10]);
        $pricing = app(ShopPricing::class);

        $this->assertSame(['price' => 450.0, 'base' => 500.0, 'promo' => false, 'negotiated' => true], $pricing->priceFor($p, $hotel));
        $this->assertSame(200.0, $pricing->priceFor($other, $hotel)['price']);
        $this->assertSame(180.0, $pricing->priceFor($other, $ngo)['price']);
        $this->assertSame(500.0, $pricing->priceFor($p)['price']);
    }
}
