<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\ProductReviewResource\Pages\ListProductReviews;
use App\Filament\Resources\ReturnRequestResource\Pages\ViewReturnRequest;
use App\Filament\Resources\ShopOrderResource\Pages\ViewShopOrder;
use App\Models\DeliveryZone;
use App\Models\DiscountCode;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductWarranty;
use App\Models\ReturnRequest;
use App\Models\ShopCategory;
use App\Models\ShopOrder;
use App\Models\StockItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PaymentService;
use App\Services\StockService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Boutique (M06) : parcours public, panier, commande, espace client, back-office (commandes, avis, retours), droits. */
class ShopScreensTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    /** Changer d'utilisateur : la session (empreinte du mot de passe) est vidée, comme après une déconnexion. */
    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    public function test_public_shop_cart_checkout_portal_and_back_office(): void
    {
        $this->seedRoles();
        Notification::fake();
        $loc = Warehouse::query()->create(['code' => 'KAL', 'name' => 'Dépôt'])->locations()->create(['code' => 'A1', 'is_default' => true]);
        $p = Product::query()->create([
            'sku' => 'BAT-200', 'category' => 'solaire', 'brand' => '[DÉMO] Marque', 'name' => ['fr' => 'Batterie lithium 200 Ah', 'en' => 'Lithium battery 200 Ah'],
            'slug' => ['fr' => 'batterie-200', 'en' => 'battery-200'], 'price' => 500, 'show_price' => true, 'orderable' => true, 'status' => 'published',
            'features' => ['capacity_ah' => 200, 'voltage_v' => 12], 'warranty_months' => 12,
        ]);
        $quoteOnly = Product::query()->create(['category' => 'solaire', 'name' => ['fr' => 'Onduleur hybride', 'en' => 'Hybrid inverter'], 'slug' => ['fr' => 'onduleur', 'en' => 'inverter'], 'status' => 'published']);
        $solar = ShopCategory::query()->get()->first(fn ($c) => $c->slugFor('fr') === 'solaire');
        $p->categories()->attach($solar->id);
        $item = StockItem::query()->create(['sku' => 'ART-BAT', 'name' => 'Batterie', 'category' => 'solaire', 'product_id' => $p->id]);
        app(StockService::class)->receive($item, $loc, 3, 300, 'initial', null, $this->staff('gestionnaire_stock'));
        DeliveryZone::query()->create(['name' => 'Kalamu', 'fee' => 5, 'communes' => ['Kalamu']]);
        DiscountCode::query()->create(['code' => 'BIENVENUE', 'type' => 'percent', 'value' => 10]);

        // Catalogue public : catégorie, filtres, recherche, fiche, comparaison.
        $this->get('/fr/boutique')->assertOk()->assertSee('Batterie lithium 200 Ah')->assertSee('Ajouter au panier')->assertSee('Demander un prix');
        $this->get('/fr/boutique/categorie/solaire')->assertOk()->assertSee('Batterie lithium 200 Ah')->assertDontSee('Onduleur hybride');
        $this->get('/en/shop/category/solar')->assertOk()->assertSee('Lithium battery 200 Ah');
        $this->get('/fr/boutique?f_capacity_ah_min=150')->assertOk()->assertSee('Batterie lithium 200 Ah')->assertDontSee('Onduleur hybride');
        $this->get('/fr/boutique?q=baterie')->assertOk()->assertSee('Batterie lithium 200 Ah');
        $this->get('/fr/boutique/batterie-200')->assertOk()->assertSee('En stock')->assertSee('Garantie 12 mois')->assertSee('200 Ah');
        $this->get('/fr/boutique/onduleur')->assertOk()->assertSee('Sur commande')->assertDontSee('Ajouter au panier');
        $this->post("/fr/boutique/comparer/{$p->id}")->assertRedirect();
        $this->post("/fr/boutique/comparer/{$quoteOnly->id}");
        $this->get('/fr/boutique/comparer')->assertOk()->assertSee('Capacité')->assertSee('Onduleur hybride');
        $this->get('/sitemap.xml')->assertOk()->assertSee('/fr/boutique/categorie/solaire');

        // Panier d'un visiteur, code de réduction, puis connexion : le panier rejoint le compte.
        $this->post('/fr/panier', ['product' => $quoteOnly->id])->assertSessionHasErrors('product');
        $this->post('/fr/panier', ['product' => $p->id, 'quantity' => 2])->assertRedirect('/fr/panier');
        $this->post('/fr/panier/code', ['code' => 'NOPE'])->assertSessionHasErrors('code');
        $this->post('/fr/panier/code', ['code' => 'bienvenue'])->assertSessionHasNoErrors();
        $this->get('/fr/panier')->assertOk()->assertSee('Réduction (BIENVENUE)')->assertSee('Se connecter pour commander');

        $client = $this->client();
        $buyer = User::factory()->create(['is_staff' => false, 'is_active' => true, 'client_id' => $client->id, 'email_verified_at' => now(), 'password' => bcrypt('secret-test-123')]);
        $this->post('/fr/connexion', ['email' => $buyer->email, 'password' => 'secret-test-123'])->assertRedirect();
        $this->assertAuthenticatedAs($buyer);
        $this->get('/fr/panier')->assertOk()->assertSee('Batterie lithium 200 Ah')->assertSee('Commander');

        // Commande avec livraison.
        $this->get('/fr/espace-client/commander')->assertOk()->assertSee('Kalamu');
        $zone = DeliveryZone::query()->first();
        $this->post('/fr/espace-client/commander', ['fulfilment' => 'delivery', 'delivery_zone_id' => $zone->id, 'contact_phone' => '+243 810 000 001', 'payment_method' => 'offline'])
            ->assertSessionHasErrors(['delivery_address', 'terms']);
        $res = $this->post('/fr/espace-client/commander', ['fulfilment' => 'delivery', 'delivery_zone_id' => $zone->id, 'delivery_address' => '12, avenue Test', 'delivery_commune' => 'Kalamu',
            'contact_phone' => '+243 810 000 001', 'payment_method' => 'offline', 'terms' => '1']);
        $order = ShopOrder::query()->sole();
        $res->assertRedirect("/fr/espace-client/commandes/{$order->id}");
        $this->assertSame(905.0, (float) $order->total); // 1 000 − 10 % + 5 de livraison
        $this->get('/fr/espace-client/commandes')->assertOk()->assertSee($order->number);
        $this->get("/fr/espace-client/commandes/{$order->id}")->assertOk()->assertSee('En attente de paiement')->assertSee($order->invoice->number);
        $this->assertStringStartsWith('%PDF', $this->get("/fr/espace-client/commandes/{$order->id}/pdf")->assertOk()->getContent());

        // Un autre client ne voit pas la commande ; le personnel est renvoyé au back-office.
        $other = User::factory()->create(['is_staff' => false, 'is_active' => true, 'client_id' => $this->client()->id, 'email_verified_at' => now()]);
        $this->as($other)->get("/fr/espace-client/commandes/{$order->id}")->assertNotFound();
        $this->as($this->staff('commercial'))->post('/fr/panier', ['product' => $p->id])->assertForbidden();

        // Back-office : paiement constaté, préparation, expédition, livraison.
        app(PaymentService::class)->record(['received_on' => today()->toDateString(), 'method' => 'mobile_money', 'amount' => 905, 'client_id' => $client->id], $this->staff('comptable'), $order->invoice);
        $this->assertSame('paid', $order->fresh()->status);
        $sales = $this->staff('responsable_commercial');
        $this->as($sales);
        foreach (['/admin/shop-orders', "/admin/shop-orders/{$order->id}", '/admin/delivery-zones', '/admin/delivery-zones/create', '/admin/discount-codes', '/admin/discount-codes/create',
            '/admin/price-lists', '/admin/price-lists/create', '/admin/product-reviews', '/admin/return-requests', '/admin/shop-categories', '/admin/shop-categories/create',
            "/admin/products/{$p->id}/edit", '/admin/products/create'] as $url) {
            $this->get($url)->assertOk();
        }
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ViewShopOrder::class, ['record' => $order->id])->assertActionHidden('ready')->callAction('prepare', ['note' => null])->assertNotified('Commande en préparation.');
        Livewire::test(ViewShopOrder::class, ['record' => $order->id])->callAction('ship', ['note' => 'Livreur en route'])->assertNotified();
        Livewire::test(ViewShopOrder::class, ['record' => $order->id])->callAction('deliver', ['note' => null])->assertNotified('Commande livrée : stock mis à jour et garanties créées.');
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame(1.0, $item->fresh()->physical());

        // Espace client : certificat de garantie, avis, demande de retour.
        $this->as($buyer);
        $this->get("/fr/espace-client/commandes/{$order->id}")->assertOk()->assertSee('Demander un retour')->assertSee('Garantie GAR-');
        $w = ProductWarranty::query()->first();
        $this->assertStringStartsWith('%PDF', $this->get("/fr/espace-client/garanties/{$w->id}")->assertOk()->getContent());
        $this->get('/fr/boutique/batterie-200')->assertSee('Donner mon avis');
        $this->post('/fr/boutique/batterie-200/avis', ['rating' => 4, 'body' => 'Conforme à la fiche.'])->assertSessionHasNoErrors();
        $this->get('/fr/boutique/batterie-200')->assertDontSee('Conforme à la fiche.');
        $line = $order->items()->first();
        $this->post("/fr/espace-client/commandes/{$order->id}/retour", ['quantities' => [$line->id => 1], 'reason' => 'Doublon'])->assertSessionHasNoErrors();

        $this->as($sales);
        Livewire::test(ListProductReviews::class)->callTableAction('approve', ProductReview::query()->first())->assertNotified('Avis publié.');
        $this->get('/fr/boutique/batterie-200')->assertSee('Conforme à la fiche.')->assertSee('Achat vérifié');
        $ret = ReturnRequest::query()->sole();
        $this->get("/admin/return-requests/{$ret->id}")->assertOk()->assertSee('Doublon');
        Livewire::test(ViewReturnRequest::class, ['record' => $ret->id])->callAction('accept', ['note' => null])->assertNotified('Retour accepté : avoir émis.');
        $this->assertNotNull($ret->fresh()->credit_note_id);

        // Droits : le technicien n'a pas accès à la boutique.
        $this->as($this->staff('technicien'))->get('/admin/shop-orders')->assertForbidden();
    }

    public function test_company_approval_from_the_client_portal(): void
    {
        $this->seedRoles();
        Notification::fake();
        $p = Product::query()->create(['category' => 'electricite', 'name' => ['fr' => 'Disjoncteur 32 A', 'en' => 'Breaker 32 A'], 'slug' => ['fr' => 'disj', 'en' => 'breaker'],
            'price' => 20, 'show_price' => true, 'orderable' => true, 'status' => 'published']);
        $client = $this->client(['requires_order_approval' => true]);
        $buyer = User::factory()->create(['is_staff' => false, 'is_active' => true, 'client_id' => $client->id, 'email_verified_at' => now()]);
        $boss = User::factory()->create(['is_staff' => false, 'is_active' => true, 'client_id' => $client->id, 'email_verified_at' => now(), 'can_approve_orders' => true]);

        $this->as($buyer)->post('/fr/panier', ['product' => $p->id, 'quantity' => 5])->assertSessionHasNoErrors();
        $this->get('/fr/espace-client/commander')->assertSee('Envoyer pour validation');
        $this->post('/fr/espace-client/commander', ['fulfilment' => 'pickup', 'contact_phone' => '+243810000001', 'payment_method' => 'offline', 'terms' => '1'])->assertRedirect();
        $order = ShopOrder::query()->sole();
        $this->assertSame('pending_approval', $order->status);
        $this->get("/fr/espace-client/commandes/{$order->id}")->assertDontSee('Valider la commande');

        $this->as($boss)->get('/fr/espace-client/commandes')->assertSee('1 commande attend votre validation.');
        $this->post("/fr/espace-client/commandes/{$order->id}/validation", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('awaiting_payment', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->invoice_id);
    }
}
