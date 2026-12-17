<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\FinanceReportsPage;
use App\Filament\Resources\ClientResource\Pages\ListClients;
use App\Filament\Resources\InvoiceResource\Pages\CreateInvoice;
use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Filament\Resources\InvoiceResource\Pages\ViewInvoice;
use App\Filament\Resources\PaymentResource\Pages\CreatePayment;
use App\Filament\Resources\PaymentResource\Pages\ViewPayment;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Quote;
use App\Services\DeliveryNoteService;
use App\Services\ExpenseService;
use App\Services\InvoicePdf;
use App\Services\InvoiceService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Écrans de la facturation (M08) : listes, fiches, actions, rapports, PDF, export Excel, droits. */
class FinanceScreensTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    public function test_finance_screens_render_and_act(): void
    {
        $this->seedRoles();
        $fin = $this->staff('comptable');
        $client = $this->client(['name' => 'Société Kauka']);
        $quote = Quote::query()->create(['group_uuid' => (string) Str::uuid(), 'number' => 'DEV-2027-0009', 'client_id' => $client->id, 'title' => 'Câblage réseau', 'currency' => 'USD', 'status' => 'accepted', 'tax_rate' => 0, 'created_by' => $fin->id]);
        $quote->items()->create(['description' => 'Câble Cat 6', 'quantity' => 100, 'unit' => 'm', 'unit_price' => 2, 'position' => 1]);
        $quote->update(['subtotal' => 200, 'total' => 200]);

        $svc = app(InvoiceService::class);
        $invoice = $svc->issue($svc->fromQuote($quote, 'final', $fin), $fin);
        $draft = $svc->fromQuote($quote, 'proforma', $fin);
        $bl = app(DeliveryNoteService::class)->fromQuote($quote, $fin);
        $expense = app(ExpenseService::class)->record(['label' => 'Carburant groupe', 'category' => 'transport', 'spent_on' => today()->toDateString(), 'amount' => 30], $fin);

        $this->actingAs($fin);
        foreach (['/admin/invoices', '/admin/invoices/create', "/admin/invoices/{$invoice->id}", "/admin/invoices/{$draft->id}/edit",
            '/admin/payments', '/admin/payments/create', '/admin/expenses', '/admin/expenses/create', "/admin/expenses/{$expense->id}",
            '/admin/delivery-notes', "/admin/delivery-notes/{$bl->id}", "/admin/delivery-notes/{$bl->id}/edit", '/admin/exchange-rates', '/admin/finance/rapports'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/admin/invoices/{$invoice->id}/edit")->assertForbidden(); // facture émise : plus modifiable
        $this->get('/admin/exchange-rates/create')->assertForbidden(); // comptable : taux en lecture seule
        $this->get('/admin/finance/rapports')->assertSee('Balance âgée')->assertSee('Société Kauka');
        $this->get('/admin/invoices')->assertSee('expert-comptable'); // avertissement TVA tant que non validée

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Paiement depuis la fiche facture : reste à payer recalculé.
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
            ->callAction('payment', ['received_on' => today()->toDateString(), 'method' => 'mobile_money', 'currency' => 'USD', 'amount' => 80])
            ->assertNotified('Paiement enregistré, reste à payer recalculé.');
        $this->assertEquals(120, (float) $invoice->refresh()->balance);

        // Encaissement non identifié, puis rapprochement depuis la file.
        Livewire::test(CreatePayment::class)
            ->fillForm(['received_on' => today()->toDateString(), 'method' => 'cash', 'currency' => 'USD', 'amount' => 20])
            ->call('create')->assertHasNoFormErrors();
        $loose = Payment::query()->where('amount', 20)->firstOrFail();
        $this->assertSame('unmatched', $loose->status);
        Livewire::test(ViewPayment::class, ['record' => $loose->id])
            ->callAction('allocate', ['invoice_id' => $invoice->id, 'amount' => 20])->assertNotified('Encaissement rapproché.');
        $this->assertEquals(100, (float) $invoice->refresh()->balance);

        // Avoir depuis la fiche.
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
            ->callAction('creditNote', ['amount' => 10, 'reason' => 'Câble non posé']);
        $this->assertSame(1, Invoice::query()->where('type', 'credit_note')->count());
        $this->assertEquals(90, (float) $invoice->refresh()->balance);

        // Facture saisie à la main.
        Livewire::test(CreateInvoice::class)
            ->fillForm(['type' => 'final', 'client_id' => $client->id, 'title' => 'Dépannage', 'currency' => 'USD', 'tax_rate' => 0,
                'items' => [['description' => 'Déplacement', 'quantity' => 1, 'unit' => 'forfait', 'unit_price' => 25, 'discount_pct' => 0]]])
            ->call('create')->assertHasNoFormErrors();
        $this->assertEquals(25, (float) Invoice::query()->where('title', 'Dépannage')->value('total'));

        // PDF de chaque type de document.
        $pdf = app(InvoicePdf::class);
        foreach (Invoice::query()->get() as $doc) {
            $this->assertStringStartsWith('%PDF', $pdf->render($doc));
        }
        $this->assertStringStartsWith('%PDF', $pdf->renderDeliveryNote($bl));

        // Export Excel d'une liste (journalisé) et d'un rapport.
        Livewire::test(ListInvoices::class)->call('exportExcel')->assertFileDownloaded();
        $xlsx = Livewire::test(ListClients::class)->call('exportExcel')->assertFileDownloaded()->effects['download']['content'];
        $tmp = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($tmp, base64_decode($xlsx));
        $zip = new \ZipArchive;
        $zip->open($tmp);
        $this->assertStringContainsString('Société Kauka', (string) $zip->getFromName('xl/sharedStrings.xml').(string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        unlink($tmp);
        Livewire::test(FinanceReportsPage::class)->call('export', 'aging')->assertFileDownloaded();
        $this->assertGreaterThanOrEqual(3, AuditLog::query()->where('event', 'export.excel')->count());

        // Droits : un commercial ou un technicien n'accède pas à la finance.
        $this->assertSame(1, Expense::query()->withoutReceipt()->count());
        $this->actingAs($this->staff('commercial'));
        $this->get('/admin/invoices')->assertForbidden();
        $this->get('/admin/finance/rapports')->assertForbidden();
        $this->actingAs($this->staff('technicien'));
        $this->get('/admin/payments')->assertForbidden();
    }
}
