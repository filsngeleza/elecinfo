<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\InvoiceResource\Pages\ViewInvoice;
use App\Filament\Resources\OnlinePaymentResource\Pages\ViewOnlinePayment;
use App\Filament\Resources\PaymentResource\Pages\ViewPayment;
use App\Filament\Widgets\WorkloadOverview;
use App\Models\Quote;
use App\Payments\Gateways\SandboxGateway;
use App\Services\InvoiceService;
use App\Services\OnlinePaymentService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Écrans des paiements en ligne (M09) : suivi, lien de paiement, reçu, remboursement, journal des notifications. */
class OnlinePaymentScreensTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    public function test_online_payment_screens(): void
    {
        $this->seedRoles();
        config(['payments.enabled' => true]);
        $fin = $this->staff('responsable_financier');
        $client = $this->client();
        $q = Quote::query()->create(['group_uuid' => (string) Str::uuid(), 'number' => 'DEV-2027-0200', 'client_id' => $client->id, 'title' => 'Caméras', 'currency' => 'USD', 'status' => 'accepted', 'tax_rate' => 0, 'created_by' => $fin->id]);
        $q->items()->create(['description' => 'Caméra IP', 'quantity' => 2, 'unit' => 'u', 'unit_price' => 80, 'position' => 1]);
        $svc = app(InvoiceService::class);
        $invoice = $svc->issue($svc->fromQuote($q, 'final', $fin), $fin);
        $op = app(OnlinePaymentService::class)->start($invoice, 'card', null, null, 'https://example.test/__UUID__')['payment'];
        app(OnlinePaymentService::class)->handleWebhook('sandbox', app(SandboxGateway::class)->buildWebhook($op, true));

        $this->actingAs($fin);
        foreach (['/admin/online-payments', "/admin/online-payments/{$op->uuid}", '/admin/payment-webhook-events', '/admin'] as $url) {
            $this->get($url)->assertOk();
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(WorkloadOverview::class)->assertSee('Rapprochement automatique (30 j)')->assertSee('100,0 %');
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->assertActionHidden('payLink'); // facture payée
        Livewire::test(ViewPayment::class, ['record' => $op->refresh()->payment_id])->callAction('receipt')->assertFileDownloaded();
        Livewire::test(ViewOnlinePayment::class, ['record' => $op->uuid])
            ->callAction('refund', ['amount' => 60, 'reason' => 'Une caméra retournée'])->assertNotified('Remboursement effectué, avoir émis.');
        $this->assertSame('partially_refunded', $op->refresh()->status);

        $this->actingAs($this->staff('comptable'));
        $this->get('/admin/payment-webhook-events')->assertForbidden();
        Livewire::test(ViewOnlinePayment::class, ['record' => $op->uuid])->assertActionHidden('refund');
    }
}
