<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Payments\GatewayManager;
use App\Payments\Gateways\SandboxGateway;
use App\Services\InvoicePdf;
use App\Services\OnlinePaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Page de paiement d'une facture, ouverte par un lien signé et daté (M09).
 * Elle affiche toujours les instructions (virement, mobile money, espèces) ; le paiement en ligne n'apparaît
 * que s'il est activé avec un prestataire disponible.
 */
class InvoicePaymentController extends Controller
{
    public function __construct(private GatewayManager $gateways, private OnlinePaymentService $online) {}

    public function show(Request $request, Invoice $invoice): View
    {
        $this->assertPayable($invoice);
        $invoice->load(['client', 'schedules']);
        $expires = (int) $request->query('expires') ?: now()->addDay()->getTimestamp();
        $expiresAt = Carbon::createFromTimestamp($expires);

        return view('site.invoice-pay', [
            'inv' => $invoice,
            'online' => $this->gateways->enabled() && in_array($invoice->status, ['issued', 'partially_paid'], true),
            'methods' => $this->gateways->enabled() ? $this->gateways->active()->methods() : [],
            'startUrl' => URL::temporarySignedRoute(app()->getLocale().'.invoices.pay.start', $expiresAt, ['invoice' => $invoice->id]),
            'pdfUrl' => URL::temporarySignedRoute(app()->getLocale().'.invoices.pay.pdf', $expiresAt, ['invoice' => $invoice->id]),
            'noindex' => true,
        ]);
    }

    public function pdf(Invoice $invoice, InvoicePdf $pdf): Response
    {
        $this->assertPayable($invoice);

        return response($pdf->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->filename($invoice).'"',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function start(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->assertPayable($invoice);
        $data = $request->validate([
            'method' => ['required', 'in:mobile_money,card'],
            'operator' => ['nullable', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);
        try {
            $r = $this->online->start($invoice, $data['method'], $data['operator'] ?? null, $data['phone'] ?? null,
                route(app()->getLocale().'.payments.status', ['payment' => '__UUID__']));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()->away($r['redirect'] ?? route(app()->getLocale().'.payments.status', ['payment' => $r['payment']->uuid]));
    }

    public function status(OnlinePayment $payment): View
    {
        $payment->load('invoice');

        return view('site.payment-status', ['p' => $payment, 'noindex' => true]);
    }

    /** Page « hébergée » du simulateur : aucun champ de carte, deux boutons réussite / échec. */
    public function sandbox(OnlinePayment $payment): View
    {
        abort_unless($this->sandboxAllowed($payment), 404);

        return view('site.payment-sandbox', ['p' => $payment->load('invoice'), 'noindex' => true]);
    }

    public function sandboxComplete(Request $request, OnlinePayment $payment): RedirectResponse
    {
        abort_unless($this->sandboxAllowed($payment), 404);
        $gw = app(SandboxGateway::class);
        $this->online->handleWebhook('sandbox', $gw->buildWebhook($payment, $request->input('outcome') === 'success'));
        $locale = $payment->client->locale ?: 'fr';

        return redirect()->route($locale.'.payments.status', ['payment' => $payment->uuid]);
    }

    private function sandboxAllowed(OnlinePayment $payment): bool
    {
        return ! app()->isProduction() && $payment->gateway === 'sandbox' && $payment->status === 'pending';
    }

    private function assertPayable(Invoice $invoice): void
    {
        abort_unless(in_array($invoice->type, Invoice::REVENUE_TYPES, true) && ! $invoice->isDraft(), 404);
    }
}
