<?php

namespace Tests\Feature\Business;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Quote;
use App\Models\User;
use App\Payments\Gateways\SandboxGateway;
use App\Services\InvoiceService;
use App\Services\OnlinePaymentService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Paiements en ligne (M09) : désactivés par défaut, notifications signées, idempotence, remboursements. */
class OnlinePaymentTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    private User $fin;

    private Client $cli;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->fin = $this->staff('responsable_financier');
        $this->cli = $this->client(['name' => 'Hôtel Baobab']);
        $q = Quote::query()->create(['group_uuid' => (string) Str::uuid(), 'number' => 'DEV-2027-0100', 'client_id' => $this->cli->id, 'title' => 'Onduleur 5 kVA', 'currency' => 'USD', 'status' => 'accepted', 'tax_rate' => 0, 'created_by' => $this->fin->id]);
        $q->items()->create(['description' => 'Onduleur', 'quantity' => 1, 'unit' => 'u', 'unit_price' => 500, 'position' => 1]);
        $q->update(['subtotal' => 500, 'total' => 500]);
        $svc = app(InvoiceService::class);
        $this->invoice = $svc->issue($svc->fromQuote($q, 'final', $this->fin), $this->fin);
    }

    private function enable(): void
    {
        config(['payments.enabled' => true, 'payments.gateway' => 'sandbox']);
    }

    private function start(string $method = 'mobile_money', string $operator = 'airtel'): OnlinePayment
    {
        return app(OnlinePaymentService::class)->start($this->invoice->refresh(), $method, $operator, '+243 816 000 111', 'https://example.test/__UUID__')['payment'];
    }

    public function test_online_payment_is_disabled_by_default_and_page_shows_instructions(): void
    {
        $this->assertFalse(config('payments.enabled'));
        $link = app(OnlinePaymentService::class)->link($this->invoice);
        $this->get($link)->assertOk()->assertSee($this->invoice->number)->assertSee('Comment régler cette facture')->assertDontSee('Payer par mobile money');
        $this->get(route('fr.invoices.pay', ['invoice' => $this->invoice->id]))->assertForbidden(); // lien non signé

        try {
            $this->start();
            $this->fail('Le paiement en ligne doit être refusé tant qu\'il est désactivé.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('pas disponible', collect($e->errors())->flatten()->first());
        }

        // Le simulateur n'est jamais disponible en production.
        $this->app['env'] = 'production';
        $this->assertFalse(app(SandboxGateway::class)->available());
    }

    public function test_each_mobile_operator_and_card_succeed_and_are_reconciled_automatically(): void
    {
        $this->enable();
        $this->invoice->update([]); // aucune modification : la facture reste figée
        $gw = app(SandboxGateway::class);
        $svc = app(OnlinePaymentService::class);
        $amounts = [];
        foreach (array_keys(config('payments.mobile_operators')) as $op) {
            $p = $this->start('mobile_money', $op);
            $p->update(['amount' => 100]); // paiement partiel par opérateur pour en tester quatre
            $this->assertSame(200, $svc->handleWebhook('sandbox', $gw->buildWebhook($p->refresh(), true)));
            $this->assertSame('succeeded', $p->refresh()->status, $op);
            $amounts[] = (float) $p->payment->amount;
        }
        $this->assertEquals(100, (float) $this->invoice->refresh()->balance);

        $card = $this->start('card');
        $this->assertNull($card->phone, 'Aucune donnée personnelle superflue pour la carte');
        $this->assertSame(200, $svc->handleWebhook('sandbox', $gw->buildWebhook($card, true)));
        $this->assertSame('paid', $this->invoice->refresh()->status);
        $this->assertSame('card', $card->refresh()->payment->method);
        $this->assertTrue($card->payment->allocations()->first()->automatic);

        $rate = app(PaymentService::class)->autoMatchRate(today()->subDay()->toDateString(), today()->toDateString());
        $this->assertSame(5, $rate['automatic']);
        $this->assertEquals(100.0, $rate['rate']);
    }

    public function test_invalid_signature_is_rejected_and_logged(): void
    {
        $this->enable();
        $p = $this->start();
        $req = app(SandboxGateway::class)->buildWebhook($p, true);
        $req->headers->set(SandboxGateway::SIGNATURE_HEADER, str_repeat('0', 64));

        $this->assertSame(401, app(OnlinePaymentService::class)->handleWebhook('sandbox', $req));
        $this->assertSame('pending', $p->refresh()->status);
        $this->assertSame(0, Payment::query()->count());
        $this->assertTrue(PaymentWebhookEvent::query()->where('signature_valid', false)->where('result', 'rejected')->exists());
        $this->assertTrue(AuditLog::query()->where('event', 'online_payment.webhook_rejected')->exists());

        // Par HTTP aussi : route hors session, réponse 401.
        $this->call('POST', '/webhooks/paiements/sandbox', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SANDBOX_SIGNATURE' => 'faux', 'HTTP_X_SANDBOX_TIMESTAMP' => (string) time()], '{"event_id":"x"}')
            ->assertStatus(401);
    }

    public function test_same_notification_twice_creates_a_single_payment(): void
    {
        $this->enable();
        $p = $this->start();
        $gw = app(SandboxGateway::class);
        $svc = app(OnlinePaymentService::class);
        $svc->handleWebhook('sandbox', $gw->buildWebhook($p, true, 'evt_same'));
        $svc->handleWebhook('sandbox', $gw->buildWebhook($p, true, 'evt_same'));
        $svc->handleWebhook('sandbox', $gw->buildWebhook($p, true, 'evt_other')); // autre notification, même transaction

        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(2, PaymentWebhookEvent::query()->where('result', 'duplicate')->count());

        // Via HTTP avec une signature valide.
        $req = $gw->buildWebhook($p, true, 'evt_same');
        $this->call('POST', '/webhooks/paiements/sandbox', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SANDBOX_SIGNATURE' => $req->header(SandboxGateway::SIGNATURE_HEADER),
            'HTTP_X_SANDBOX_TIMESTAMP' => $req->header(SandboxGateway::TIMESTAMP_HEADER),
        ], $req->getContent())->assertOk();
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_failed_transaction_creates_no_payment(): void
    {
        $this->enable();
        $p = $this->start();
        app(OnlinePaymentService::class)->handleWebhook('sandbox', app(SandboxGateway::class)->buildWebhook($p, false));
        $this->assertSame('failed', $p->refresh()->status);
        $this->assertStringContainsString('insuffisant', $p->failure_reason);
        $this->assertSame(0, Payment::query()->count());
        $this->assertEquals(500, (float) $this->invoice->refresh()->balance);
    }

    public function test_refund_generates_a_credit_note_and_an_audit_trail(): void
    {
        $this->enable();
        $p = $this->start('card');
        app(OnlinePaymentService::class)->handleWebhook('sandbox', app(SandboxGateway::class)->buildWebhook($p, true));
        $this->assertSame('paid', $this->invoice->refresh()->status);

        try {
            app(OnlinePaymentService::class)->refund($p->refresh(), 50, 'Geste commercial', $this->staff('comptable'));
            $this->fail('Un comptable ne rembourse pas.');
        } catch (ValidationException) {
        }

        $refund = app(OnlinePaymentService::class)->refund($p->refresh(), 150, 'Onduleur livré en 3 kVA au lieu de 5', $this->fin);
        $this->assertSame('succeeded', $refund->status);
        $this->assertSame('credit_note', $refund->creditNote->type);
        $this->assertEquals(150, (float) $refund->creditNote->total);
        $this->assertSame('partially_refunded', $p->refresh()->status);
        $this->assertEquals(350, $p->refundable());
        $inv = $this->invoice->refresh();
        $this->assertEquals(0, (float) $inv->balance, 'Avoir et sortie d\'argent se compensent');
        $this->assertEquals(350, (float) $inv->paid_total);
        $this->assertTrue(AuditLog::query()->where('event', 'online_payment.refunded')->exists());

        app(OnlinePaymentService::class)->refund($p->refresh(), 350, 'Annulation', $this->fin);
        $this->assertSame('refunded', $p->refresh()->status);
    }

    public function test_cash_is_restricted_to_authorised_roles_and_audited(): void
    {
        $svc = app(PaymentService::class);
        try {
            $svc->record(['received_on' => today()->toDateString(), 'method' => 'cash', 'amount' => 10], $this->staff('responsable_commercial'));
            $this->fail('Espèces refusées pour ce rôle.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('espèces', collect($e->errors())->flatten()->first());
        }
        $p = $svc->record(['received_on' => today()->toDateString(), 'method' => 'cash', 'amount' => 10, 'client_id' => $this->cli->id], $this->staff('comptable'));
        $this->assertTrue(AuditLog::query()->where('event', 'payment.recorded')->where('subject_id', $p->id)->exists());

        // Un virement reçu se rapproche d'une facture.
        $bank = $svc->record(['received_on' => today()->toDateString(), 'method' => 'bank', 'amount' => 200, 'client_id' => $this->cli->id], $this->fin);
        $svc->allocate($bank, $this->invoice, 200, $this->fin);
        $this->assertEquals(300, (float) $this->invoice->refresh()->balance);
        $this->assertFalse($bank->allocations()->first()->automatic);
    }

    public function test_public_flow_through_the_sandbox(): void
    {
        $this->enable();
        $link = app(OnlinePaymentService::class)->link($this->invoice);
        $page = $this->get($link)->assertOk()->assertSee('Payer par mobile money')->assertSee('Payer par carte');
        preg_match('/action="([^"]+)"/', $page->getContent(), $m);
        $start = html_entity_decode($m[1]);

        $this->post($start, ['method' => 'mobile_money', 'operator' => 'orange', 'phone' => '+243 990 000 000'])->assertRedirectContains('/paiement-test/');
        $p = OnlinePayment::query()->latest('id')->firstOrFail();
        $this->get(route('payments.sandbox', ['payment' => $p->uuid]))->assertOk()->assertSee('aucun argent réel');
        $this->post(route('payments.sandbox.complete', ['payment' => $p->uuid]), ['outcome' => 'success'])->assertRedirect(route('fr.payments.status', ['payment' => $p->uuid]));
        $this->get(route('fr.payments.status', ['payment' => $p->uuid]))->assertOk()->assertSee('Paiement reçu');
        $this->assertSame('paid', $this->invoice->refresh()->status);
        $this->get(route('payments.sandbox', ['payment' => $p->uuid]))->assertNotFound(); // transaction terminée
    }
}
