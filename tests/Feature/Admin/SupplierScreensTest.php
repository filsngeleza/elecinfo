<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\SupplierReport;
use App\Filament\RelationManagers\ContractsRelationManager;
use App\Filament\Resources\SourcingRequestResource\Pages\CreateSourcingRequest;
use App\Filament\Resources\SourcingRequestResource\Pages\ViewSourcingRequest;
use App\Filament\Resources\SourcingRequestResource\RelationManagers\OffersRelationManager;
use App\Filament\Resources\SupplierResource\Pages\ViewSupplier;
use App\Filament\Resources\SupplierResource\RelationManagers\RatingsRelationManager;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\SourcingRequest;
use App\Models\Supplier;
use App\Models\SupplierDocument;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Écrans Fournisseurs et partenaires (M15). */
class SupplierScreensTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    public function test_supplier_screens_render_and_act(): void
    {
        $this->seedRoles();
        Notification::fake();
        $sk = $this->staff('gestionnaire_stock');
        $s = Supplier::query()->create(['name' => 'Kin Solaire', 'categories' => ['solaire']]);
        $b = Supplier::query()->create(['name' => 'Batteries RDC']);
        $s->contacts()->create(['name' => 'Jean Contact', 'is_primary' => true]);
        $po = PurchaseOrder::query()->create(['supplier_id' => $s->id, 'number' => 'BC-2026-0001', 'status' => 'received', 'total' => 300, 'issued_at' => now()->subDays(10), 'expected_on' => today()->subDays(2), 'received_at' => now()->subDays(3)]);
        SupplierDocument::query()->create(['supplier_id' => $s->id, 'type' => 'attestation_fiscale', 'expires_on' => today()->subDay()]);
        $partner = Partner::query()->create(['name' => 'Partenaire technique', 'kind' => 'partner']);

        $this->actingAs($sk);
        foreach (['/admin/suppliers', "/admin/suppliers/{$s->id}", '/admin/sourcing-requests', '/admin/sourcing-requests/create', '/admin/achats/fournisseurs'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/admin/suppliers/{$s->id}")->assertSee('100,0 %')->assertSee('1 expiré(s)');
        $this->get('/admin/suppliers')->assertSee('Expiré');

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(RatingsRelationManager::class, ['ownerRecord' => $s, 'pageClass' => ViewSupplier::class])
            ->callTableAction('rate', null, ['purchase_order_id' => $po->id, 'quality' => 5, 'delay' => 5, 'price' => 4])
            ->assertNotified('Évaluation enregistrée.');
        $this->get("/admin/suppliers/{$s->id}")->assertSee('4,7 / 5');

        Livewire::test(ContractsRelationManager::class, ['ownerRecord' => $s, 'pageClass' => ViewSupplier::class])
            ->callTableAction('create', null, ['title' => 'Accord de distribution', 'starts_on' => today()->subYear()->toDateString(), 'ends_on' => today()->addDays(20)->toDateString(), 'notice_days' => 0, 'alert_days' => 30])
            ->assertHasNoTableActionErrors()->assertSee('Échéance proche');

        // Consultation : deux offres, comparaison, choix justifié.
        Livewire::test(CreateSourcingRequest::class)->fillForm(['title' => 'Batteries 200 Ah'])->call('create')->assertHasNoFormErrors();
        $r = SourcingRequest::query()->firstOrFail();
        foreach ([[$s->id, 1000, 10], [$b->id, 900, 30]] as [$sid, $amount, $days]) {
            Livewire::test(OffersRelationManager::class, ['ownerRecord' => $r, 'pageClass' => ViewSourcingRequest::class])
                ->callTableAction('create', null, ['supplier_id' => $sid, 'amount' => $amount, 'currency' => 'USD', 'lead_time_days' => $days])->assertHasNoTableActionErrors();
        }
        $this->get("/admin/sourcing-requests/{$r->id}")->assertSee('Tableau comparatif')->assertSee('Batteries RDC');
        $offer = $r->offers()->where('supplier_id', $s->id)->first();
        Livewire::test(ViewSourcingRequest::class, ['record' => $r->id])
            ->callAction('select', ['offer_id' => $offer->id, 'note' => 'Délai plus court'])->assertNotified('Offre retenue.');
        $this->assertSame($offer->id, $r->fresh()->selected_offer_id);

        Livewire::test(SupplierReport::class)->assertSee('Kin Solaire')->call('export')->assertFileDownloaded();

        // Partenaire : statut d'autorisation visible dans la liste (back-office contenus).
        $this->actingAs($this->staff('editeur_contenu'))->get('/admin/partners')->assertSee('Sans autorisation');
        $this->get("/admin/partners/{$partner->id}/edit")->assertOk();

        // Droits.
        $this->actingAs($this->staff('commercial'))->get('/admin/suppliers')->assertForbidden();
        $this->actingAs($this->staff('technicien'))->get('/admin/sourcing-requests/create')->assertForbidden();
    }
}
