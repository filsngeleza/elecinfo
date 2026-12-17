<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\ReorderSuggestions;
use App\Filament\Pages\StockValuation;
use App\Filament\Resources\PurchaseOrderResource\Pages\ViewPurchaseOrder;
use App\Filament\Resources\PurchaseRequestResource\Pages\ViewPurchaseRequest;
use App\Filament\Resources\StockCountResource\Pages\CreateStockCount;
use App\Filament\Resources\StockCountResource\Pages\ViewStockCount;
use App\Filament\Resources\StockCountResource\RelationManagers\LinesRelationManager;
use App\Filament\Resources\StockItemResource\Pages\ListStockItems;
use App\Filament\Resources\StockItemResource\Pages\ViewStockItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\StockCount;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\StockService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Écrans Stocks et Achats (M07) : listes, fiches, mouvements, achats, réception, inventaire, valorisation, droits. */
class StockScreensTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    public function test_stock_screens_render_and_act(): void
    {
        $this->seedRoles();
        Notification::fake();
        $sk = $this->staff('gestionnaire_stock');
        $w = Warehouse::query()->create(['code' => 'KAL', 'name' => 'Dépôt Kalamu']);
        $a1 = $w->locations()->create(['code' => 'A1', 'is_default' => true]);
        $a2 = $w->locations()->create(['code' => 'A2']);
        $supplier = Supplier::query()->create(['name' => 'Solaire Import', 'categories' => ['solaire']]);
        $item = StockItem::query()->create(['sku' => 'BAT-200', 'name' => 'Batterie 200 Ah', 'category' => 'solaire', 'min_qty' => 2, 'reorder_qty' => 10]);
        $item->suppliers()->attach($supplier->id, ['unit_price' => 150, 'preferred' => true]);
        app(StockService::class)->receive($item, $a1, 5, 150, 'initial', null, $sk);

        $this->actingAs($sk);
        foreach (['/admin/stock-items', '/admin/stock-items/create', "/admin/stock-items/{$item->id}", "/admin/stock-items/{$item->id}/edit",
            '/admin/stock-movements', '/admin/warehouses', '/admin/warehouses/create', "/admin/warehouses/{$w->id}/edit",
            '/admin/suppliers', '/admin/suppliers/create', "/admin/suppliers/{$supplier->id}", '/admin/purchase-requests', '/admin/purchase-requests/create',
            '/admin/purchase-orders', '/admin/purchase-orders/create', '/admin/stock-counts', '/admin/stock-counts/create',
            '/admin/stocks/reapprovisionnement', '/admin/stocks/valorisation'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/admin/stock-items/{$item->id}")->assertSee('BAT-200')->assertSee('<svg', false);
        $this->get('/admin/suppliers?tableSearch=solaire')->assertSee('Solaire Import'); // recherche par catégorie

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Vente avec précision, puis transfert tracé en sortie et en entrée.
        Livewire::test(ViewStockItem::class, ['record' => $item->id])
            ->callAction('exit', ['location' => $a1->id, 'reason' => 'sale', 'quantity' => 1, 'notes' => 'Vente comptoir'])->assertNotified('Sortie enregistrée.');
        Livewire::test(ViewStockItem::class, ['record' => $item->id])
            ->callAction('transfer', ['from' => $a1->id, 'to' => $a2->id, 'quantity' => 2])->assertNotified('Transfert enregistré (sortie et entrée).');
        $this->assertSame(2.0, $item->physical($a2->id));
        $pdf = Livewire::test(ViewStockItem::class, ['record' => $item->id])->callAction('label')->assertFileDownloaded('ELECINFO_etiquettes_articles.pdf');
        $this->assertStringStartsWith('%PDF', base64_decode($pdf->effects['download']['content']));
        Livewire::test(ListStockItems::class)->callTableBulkAction('labels', [$item->id])->assertFileDownloaded();

        // Sortie qui fait passer sous le seuil : suggestion, puis demande d'achat depuis la page.
        Livewire::test(ViewStockItem::class, ['record' => $item->id])
            ->callAction('exit', ['location' => $a2->id, 'reason' => 'loss', 'quantity' => 2, 'notes' => 'Casse au déchargement']);
        Livewire::test(ReorderSuggestions::class)->assertSee('BAT-200')->call('createRequest')->assertRedirect();
        $req = PurchaseRequest::query()->firstOrFail();
        $this->assertSame(10.0, (float) $req->items()->value('quantity'));

        // Validation par un tiers puis bon de commande, émission, PDF, réception partielle.
        Livewire::test(ViewPurchaseRequest::class, ['record' => $req->id])->callAction('submit')->assertNotified('Demande soumise.');
        $this->actingAs($this->staff('responsable_financier'));
        Livewire::test(ViewPurchaseRequest::class, ['record' => $req->id])->callAction('approve')->assertNotified('Demande validée.');
        $this->actingAs($sk);
        Livewire::test(ViewPurchaseRequest::class, ['record' => $req->id])->callAction('order', ['supplier_id' => $supplier->id])->assertRedirect();
        $po = PurchaseOrder::query()->firstOrFail();
        $this->get("/admin/purchase-orders/{$po->id}/edit")->assertOk();
        Livewire::test(ViewPurchaseOrder::class, ['record' => $po->id])->callAction('issue')->assertNotified('Bon de commande émis.');
        $po->refresh();
        $this->get("/admin/purchase-orders/{$po->id}")->assertOk()->assertSee($po->number);
        Livewire::test(ViewPurchaseOrder::class, ['record' => $po->id])->callAction('pdf')->assertFileDownloaded('ELECINFO_'.$po->number.'.pdf');
        $line = $po->items()->first();
        Livewire::test(ViewPurchaseOrder::class, ['record' => $po->id])
            ->callAction('receive', ['location' => $a1->id, 'delivery_ref' => 'BL-778', 'lines' => [$line->id => ['quantity' => 4, 'rejected' => 0]]])
            ->assertNotified('Réception enregistrée, stock mis à jour.');
        $this->assertSame('partially_received', $po->fresh()->status);
        $this->get("/admin/purchase-orders/{$po->id}")->assertSee('BL-778');

        // Inventaire : ouverture, comptage, validation par une autre personne.
        Livewire::test(CreateStockCount::class)->fillForm(['stock_location_id' => $a1->id])->call('create')->assertHasNoFormErrors();
        $count = StockCount::query()->firstOrFail();
        $lineId = $count->lines()->where('stock_item_id', $item->id)->value('id');
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $count, 'pageClass' => ViewStockCount::class])
            ->callTableAction('edit', $lineId, ['counted_qty' => 5, 'note' => 'Recomptage'])->assertHasNoTableActionErrors();
        $this->actingAs($this->staff('responsable_financier'));
        Livewire::test(ViewStockCount::class, ['record' => $count->id])->callAction('validate')->assertNotified('Inventaire validé, ajustements enregistrés.');
        $this->assertSame('validated', $count->fresh()->status);

        // Valorisation et export.
        Livewire::test(StockValuation::class)->assertSee('BAT-200')->call('export')->assertFileDownloaded();

        // Droits : commercial sans accès, technicien en lecture seule.
        $this->actingAs($this->staff('commercial'))->get('/admin/stock-items')->assertForbidden();
        $this->actingAs($this->staff('technicien'));
        $this->get("/admin/stock-items/{$item->id}")->assertOk();
        $this->get('/admin/stock-items/create')->assertForbidden();
        $this->get('/admin/purchase-orders/create')->assertForbidden();
    }
}
