<?php

namespace Tests\Feature\Business;

use App\Models\Client;
use App\Models\DeliveryNote;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Quote;
use App\Models\User;
use App\Services\DeliveryNoteService;
use App\Services\ExpenseService;
use App\Services\FinanceReports;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Services\ProjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Règles métier de la facturation et de la gestion financière (M08). */
class InvoicingTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    private InvoiceService $inv;

    private PaymentService $pay;

    private User $fin;

    private Client $cli;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Carbon::setTestNow('2027-04-15 10:00:00');
        $this->inv = app(InvoiceService::class);
        $this->pay = app(PaymentService::class);
        $this->fin = $this->staff('responsable_financier');
        $this->cli = $this->client();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Devis accepté de 1 000 USD HT (deux lignes), TVA 16 %. */
    private int $quoteNo = 0;

    private function acceptedQuote(string $status = 'accepted', float $tax = 16): Quote
    {
        $q = Quote::query()->create(['group_uuid' => (string) Str::uuid(), 'number' => sprintf('DEV-2027-%04d', ++$this->quoteNo), 'client_id' => $this->cli->id, 'title' => 'Installation électrique', 'currency' => 'USD', 'status' => $status, 'tax_rate' => $tax, 'created_by' => $this->fin->id]);
        $q->items()->create(['description' => 'Tableau électrique', 'quantity' => 1, 'unit' => 'u', 'unit_price' => 600, 'position' => 1]);
        $q->items()->create(['description' => 'Main-d\'œuvre', 'quantity' => 4, 'unit' => 'j', 'unit_price' => 100, 'position' => 2]);
        $q->update(['subtotal' => 1000, 'tax_total' => $tax * 10, 'total' => 1000 + $tax * 10]);

        return $q->refresh();
    }

    private function expectError(callable $fn, string $contains): void
    {
        try {
            $fn();
            $this->fail('Une erreur de validation était attendue : '.$contains);
        } catch (ValidationException $e) {
            $this->assertStringContainsString($contains, collect($e->errors())->flatten()->implode(' '));
        }
    }

    public function test_accepted_quote_is_invoiced_without_retyping_and_issued_invoice_is_frozen(): void
    {
        $this->expectError(fn () => $this->inv->fromQuote($this->acceptedQuote('sent'), 'final', $this->fin), 'devis accepté');

        $quote = $this->acceptedQuote();
        $invoice = $this->inv->fromQuote($quote, 'final', $this->fin);
        $this->assertSame(2, $invoice->items()->count());
        $this->assertEquals(1000, (float) $invoice->subtotal);
        $this->assertEquals(1160, (float) $invoice->total);
        $this->assertNull($invoice->number);

        $invoice = $this->inv->issue($invoice, $this->fin);
        $this->assertSame('FAC-2027-0001', $invoice->number);
        $this->assertSame('issued', $invoice->status);
        $this->assertSame('2027-05-15', $invoice->due_on->toDateString());

        // Figée : ni l'en-tête ni les lignes ne changent, la suppression est refusée.
        $this->expectError(fn () => $invoice->update(['title' => 'Autre']), 'avoir');
        $this->expectError(fn () => $invoice->items()->first()->update(['unit_price' => 1]), 'plus modifiables');
        $this->expectError(fn () => $invoice->delete(), 'ne peut pas être supprimée');
        $this->expectError(fn () => $this->inv->fromQuote($quote, 'final', $this->fin), 'déjà une facture définitive');
    }

    public function test_proforma_has_its_own_numbering_and_never_counts_in_revenue(): void
    {
        $quote = $this->acceptedQuote('approved');
        $pro = $this->inv->issue($this->inv->fromQuote($quote, 'proforma', $this->fin), $this->fin);
        $this->assertSame('PRO-2027-0001', $pro->number);
        $this->assertEquals(0, (float) $pro->balance);

        $quote->update(['status' => 'accepted']);
        $final = $this->inv->issue($this->inv->fromProforma($pro, $this->fin), $this->fin);
        $this->assertSame('FAC-2027-0001', $final->number);

        $revenue = app(FinanceReports::class)->revenue('2027-04-01', '2027-04-30');
        $this->assertEquals(1000, $revenue['USD']['ht']);
        $this->assertEquals(1160, $revenue['USD']['ttc']);
        $this->assertSame(1, $revenue['USD']['count']);

        // Une pro forma ne reçoit pas de paiement.
        $payment = $this->pay->record(['received_on' => '2027-04-15', 'method' => 'cash', 'amount' => 100, 'client_id' => $this->cli->id], $this->fin);
        $this->expectError(fn () => $this->pay->allocate($payment, $pro, 100, $this->fin), 'n\'attend pas de paiement');
    }

    public function test_final_invoice_deducts_deposits_received(): void
    {
        $quote = $this->acceptedQuote();
        $deposit = $this->inv->issue($this->inv->fromQuote($quote, 'deposit', $this->fin, 60), $this->fin);
        $this->assertEquals(696, (float) $deposit->total); // 60 % de 1 160
        $this->pay->record(['received_on' => '2027-04-15', 'method' => 'mobile_money', 'amount' => 696], $this->fin, $deposit);
        $this->assertSame('paid', $deposit->refresh()->status);

        $final = $this->inv->fromQuote($quote, 'final', $this->fin);
        $this->assertEquals(696, (float) $final->deposits_deducted, 'Aperçu de la déduction dès le brouillon');
        $final = $this->inv->issue($final, $this->fin);
        $this->assertEquals(696, (float) $final->deposits_deducted);
        $this->assertEquals(464, (float) $final->balance);
        $this->assertSame(1, $final->depositDeductions()->count());

        // Le CA n'est pas compté deux fois : 600 HT d'acompte + 400 HT de solde.
        $revenue = app(FinanceReports::class)->revenue('2027-04-01', '2027-04-30');
        $this->assertEquals(1000, $revenue['USD']['ht']);
        $this->assertEquals(1160, $revenue['USD']['ttc']);
    }

    public function test_partial_payments_recompute_balance_and_schedule(): void
    {
        $invoice = $this->inv->issue($this->inv->fromQuote($this->acceptedQuote(), 'final', $this->fin), $this->fin);
        $this->expectError(fn () => $this->inv->setSchedule($invoice, [['label' => 'A', 'due_on' => '2027-05-01', 'amount' => 500]], $this->fin), 'doit égaler');
        $this->inv->setSchedule($invoice, [
            ['label' => 'Première échéance', 'due_on' => '2027-04-10', 'amount' => 580],
            ['label' => 'Seconde échéance', 'due_on' => '2027-05-10', 'amount' => 580],
        ], $this->fin);
        $first = $invoice->schedules()->first();
        $this->assertTrue($first->isLate(), 'Échéance passée non payée : en retard');

        $this->pay->record(['received_on' => '2027-04-15', 'method' => 'cash', 'amount' => 300], $this->fin, $invoice);
        $invoice->refresh();
        $this->assertEquals(860, (float) $invoice->balance);
        $this->assertSame('partially_paid', $invoice->status);
        $this->assertSame(['partial', 'pending'], $invoice->schedules()->pluck('status')->all());

        $this->pay->record(['received_on' => '2027-04-16', 'method' => 'bank', 'amount' => 400], $this->fin, $invoice);
        $invoice->refresh();
        $this->assertEquals(460, (float) $invoice->balance);
        $this->assertSame(['paid', 'partial'], $invoice->schedules()->pluck('status')->all());

        // Un paiement supérieur au reste n'est affecté qu'à hauteur du reste ; le surplus reste à rapprocher.
        $p = $this->pay->record(['received_on' => '2027-04-17', 'method' => 'bank', 'amount' => 500], $this->fin, $invoice);
        $this->assertSame('paid', $invoice->refresh()->status);
        $this->assertEquals(0, (float) $invoice->balance);
        $this->assertSame('partial', $p->status);
        $this->assertEquals(40, $p->unallocated());
    }

    public function test_credit_note_reduces_the_receivable(): void
    {
        $invoice = $this->inv->issue($this->inv->fromQuote($this->acceptedQuote(), 'final', $this->fin), $this->fin);
        $this->expectError(fn () => $this->inv->creditNote($invoice, 100, '', $this->fin), 'motif');
        $this->expectError(fn () => $this->inv->creditNote($invoice, 2000, 'Erreur', $this->fin), 'dépasse');

        $credit = $this->inv->creditNote($invoice, 116, 'Remise commerciale accordée après livraison', $this->fin);
        $this->assertSame('AV-2027-0001', $credit->number);
        $this->assertEquals(100, (float) $credit->subtotal);
        $this->assertEquals(116, (float) $credit->total);
        $invoice->refresh();
        $this->assertEquals(116, (float) $invoice->credited_total);
        $this->assertEquals(1044, (float) $invoice->balance);

        $revenue = app(FinanceReports::class)->revenue('2027-04-01', '2027-04-30');
        $this->assertEquals(900, $revenue['USD']['ht']);
        $this->assertSame(1, $revenue['USD']['credit_notes']);
    }

    public function test_aged_receivables_are_bucketed(): void
    {
        $dates = ['2027-04-10' => '0-30', '2027-03-01' => '31-60', '2027-01-20' => '61-90', '2026-12-01' => '90+'];
        foreach (array_keys($dates) as $d) {
            $this->inv->issue($this->inv->fromQuote($this->acceptedQuote(), 'deposit', $this->fin, 10), $this->fin, $d);
        }
        $aging = app(FinanceReports::class)->aging('2027-04-15');
        $row = $aging['rows'][0];
        foreach ($dates as $bucket) {
            $this->assertEquals(116, $row[$bucket], $bucket);
        }
        $this->assertEquals(464, $aging['totals']['USD']['total']);
        $this->assertSame('90+', FinanceReports::bucket(91));
        $this->assertSame('0-30', FinanceReports::bucket(30));
    }

    public function test_documents_keep_the_exchange_rate_of_their_issue_date(): void
    {
        $quote = $this->acceptedQuote();
        $quote->update(['currency' => 'CDF']);
        $draft = $this->inv->fromQuote($quote, 'deposit', $this->fin, 50);
        $this->expectError(fn () => $this->inv->issue($draft, $this->fin), 'taux de change');

        ExchangeRate::query()->create(['rate_date' => '2027-04-01', 'currency' => 'CDF', 'rate' => 2800]);
        $invoice = $this->inv->issue($draft->refresh(), $this->fin);
        $this->assertEquals(2800, (float) $invoice->exchange_rate);

        ExchangeRate::query()->create(['rate_date' => '2027-04-14', 'currency' => 'CDF', 'rate' => 2900]);
        $this->assertEquals(2800, (float) $invoice->refresh()->exchange_rate, 'Le taux du document ne change plus');
        $this->assertEquals(2900, ExchangeRate::rateOn('2027-04-15'));

        // Paiement en USD d'une facture en CDF, converti au taux du jour de l'encaissement.
        $this->pay->record(['received_on' => '2027-04-15', 'method' => 'bank', 'amount' => 0.1, 'currency' => 'USD'], $this->fin, $invoice);
        $this->assertEquals(290, (float) $invoice->refresh()->paid_total);
        $this->assertEquals(290, (float) $invoice->balance);
    }

    public function test_unmatched_payments_wait_in_the_queue_and_auto_match_by_reference(): void
    {
        $invoice = $this->inv->issue($this->inv->fromQuote($this->acceptedQuote(), 'final', $this->fin), $this->fin);
        $loose = $this->pay->record(['received_on' => '2027-04-15', 'method' => 'mobile_money', 'amount' => 200, 'external_reference' => 'TX 99812'], $this->fin);
        $this->assertSame('unmatched', $loose->status);
        $this->assertSame(1, Payment::query()->where('status', '!=', 'matched')->count());

        $auto = $this->pay->record(['received_on' => '2027-04-15', 'method' => 'mobile_money', 'amount' => 300, 'external_reference' => 'Paiement '.strtolower($invoice->number)], $this->fin);
        $this->assertSame('matched', $auto->status);
        $this->assertEquals(860, (float) $invoice->refresh()->balance);

        // Rapprochement manuel, puis annulation : le reste à payer suit.
        $this->assertTrue($this->pay->candidates($loose)->contains($invoice));
        $alloc = $this->pay->allocate($loose, $invoice, 200, $this->fin);
        $this->assertSame('matched', $loose->refresh()->status);
        $this->assertEquals(660, (float) $invoice->refresh()->balance);
        $this->pay->unallocate($alloc, $this->fin);
        $this->assertSame('unmatched', $loose->refresh()->status);
        $this->assertEquals(860, (float) $invoice->refresh()->balance);

        $other = $this->client(['name' => 'Autre client']);
        $p = $this->pay->record(['received_on' => '2027-04-15', 'method' => 'cash', 'amount' => 50, 'client_id' => $other->id], $this->fin);
        $this->expectError(fn () => $this->pay->allocate($p, $invoice, 50, $this->fin), 'autre client');
    }

    public function test_delivery_note_is_linked_to_order_and_invoice(): void
    {
        $quote = $this->acceptedQuote();
        $invoice = $this->inv->issue($this->inv->fromQuote($quote, 'final', $this->fin), $this->fin);
        $svc = app(DeliveryNoteService::class);
        $bl = $svc->fromQuote($quote, $this->fin);
        $this->assertSame($quote->id, $bl->quote_id);
        $this->assertSame($invoice->id, $bl->invoice_id);
        $this->assertSame(2, $bl->items()->count());
        $bl = $svc->issue($bl, $this->fin);
        $this->assertSame('BL-2027-0001', $bl->number);
        $this->expectError(fn () => $svc->markDelivered($bl, '', '2027-04-15', $this->fin), 'réceptionné');
        $this->assertSame('delivered', $svc->markDelivered($bl, 'M. Kabasele', '2027-04-15', $this->fin)->status);

        $orphan = DeliveryNote::query()->create(['client_id' => $this->cli->id, 'status' => 'draft']);
        $orphan->items()->create(['description' => 'Câble', 'quantity' => 10]);
        $this->expectError(fn () => $svc->issue($orphan, $this->fin), 'commande');
    }

    public function test_expenses_flag_missing_receipts_and_feed_project_margin(): void
    {
        Storage::fake('local');
        $pm = $this->staff('chef_projet');
        $quote = $this->acceptedQuote();
        $project = app(ProjectService::class)->createFromQuote($quote, 'electrique', $pm);
        $svc = app(ExpenseService::class);

        $noReceipt = $svc->record(['label' => 'Carburant', 'category' => 'transport', 'spent_on' => '2027-04-12', 'amount' => 50, 'project_id' => $project->id], $this->fin);
        $this->assertFalse($noReceipt->hasReceipt());
        $pdf = UploadedFile::fake()->createWithContent('facture.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $withReceipt = $svc->record(['label' => 'Disjoncteurs', 'category' => 'achat_materiel', 'spent_on' => '2027-04-12', 'amount' => 250, 'project_id' => $project->id], $this->fin, $pdf);
        $this->assertTrue($withReceipt->hasReceipt());
        $this->assertSame('justificatif', $withReceipt->receipt->category);
        $this->assertSame(1, Expense::query()->withoutReceipt()->count());
        $this->assertSame(1, app(FinanceReports::class)->expenses('2027-04-01', '2027-04-30')['without_receipt']);

        // Les dépenses alimentent les coûts réels du projet (M05).
        $this->assertEquals(300, (float) $project->expenses()->sum('amount'));
        $this->assertSame('materiel', $project->expenses()->where('label', 'Disjoncteurs')->value('nature'));

        $invoice = $this->inv->issue($this->inv->fromQuote($quote, 'final', $this->fin), $this->fin);
        $this->assertSame($project->id, $invoice->project_id);
        $margin = app(FinanceReports::class)->projectMargin(Project::query()->find($project->id));
        $this->assertEquals(1000, $margin['revenue']);
        $this->assertEquals(300, $margin['costs']);
        $this->assertEquals(700, $margin['margin']);
        $this->assertEquals(70.0, $margin['margin_pct']);
    }

    public function test_collections_by_method_for_a_period(): void
    {
        foreach ([['cash', 100, '2027-04-02'], ['cash', 50, '2027-04-20'], ['mobile_money', 70, '2027-04-03'], ['bank', 500, '2027-03-30'], ['bank', 40, '2027-04-30']] as [$m, $a, $d]) {
            $this->pay->record(['received_on' => $d, 'method' => $m, 'amount' => $a], $this->fin);
        }
        $c = app(FinanceReports::class)->collections('2027-04-01', '2027-04-30');
        $this->assertEquals(150, $c['USD']['cash']['total']);
        $this->assertSame(2, $c['USD']['cash']['count']);
        $this->assertEquals(70, $c['USD']['mobile_money']['total']);
        $this->assertEquals(40, $c['USD']['bank']['total'], 'Le dernier jour de la période est inclus');
    }

    public function test_finance_permissions_follow_the_role_matrix(): void
    {
        $this->assertTrue($this->staff('comptable')->can('finance.payments'));
        $this->assertFalse($this->staff('comptable')->can('finance.rates'));
        $this->assertTrue($this->fin->can('finance.rates'));
        $this->assertFalse($this->staff('commercial')->can('finance.view'));
        $this->assertFalse($this->staff('technicien')->can('finance.view'));
    }
}
