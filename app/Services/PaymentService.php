<?php

namespace App\Services;

use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Sequence;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Encaissements et rapprochement (M08).
 * Un encaissement est enregistré tel qu'il est reçu (espèces, banque, mobile money), puis rapproché d'une ou
 * plusieurs factures. Tant qu'il n'est pas entièrement rapproché, il apparaît dans la file de traitement.
 * Le reste à payer de chaque facture est recalculé à chaque rapprochement.
 */
class PaymentService
{
    public function __construct(private InvoiceService $invoices) {}

    /**
     * @param  array{received_on: string, method: string, amount: float|string, currency?: string, client_id?: int|null, external_reference?: string|null, payer_name?: string|null, notes?: string|null}  $data
     */
    public function record(array $data, ?User $by, ?Invoice $invoice = null, bool $automatic = false): Payment
    {
        // Espèces (M09) : seuls les rôles autorisés saisissent un encaissement en espèces ; chaque saisie est auditée.
        if (($data['method'] ?? null) === 'cash' && ! $by?->can('finance.cash')) {
            throw ValidationException::withMessages(['method' => 'Vous n\'êtes pas autorisé à enregistrer un paiement en espèces.']);
        }
        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Le montant encaissé doit être positif.']);
        }
        if (! isset(Payment::METHODS[$data['method'] ?? ''])) {
            throw ValidationException::withMessages(['method' => 'Mode de paiement inconnu.']);
        }
        $currency = $data['currency'] ?? 'USD';
        $rate = ExchangeRate::rateOn($data['received_on']);
        if ($currency !== 'USD' && $rate === null) {
            throw ValidationException::withMessages(['currency' => 'Aucun taux de change USD/CDF n\'est enregistré à cette date.']);
        }

        return DB::transaction(function () use ($data, $by, $invoice, $amount, $currency, $rate, $automatic) {
            $payment = Payment::query()->create([
                'reference' => Sequence::next('payment', 'ENC'),
                'client_id' => $data['client_id'] ?? $invoice?->client_id,
                'received_on' => $data['received_on'],
                'method' => $data['method'],
                'external_reference' => $data['external_reference'] ?? null,
                'payer_name' => $data['payer_name'] ?? null,
                'currency' => $currency,
                'exchange_rate' => $rate,
                'amount' => $amount,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $by?->id,
            ]);
            Audit::log('payment.recorded', $payment, ['amount' => $amount, 'currency' => $currency, 'method' => $payment->method], $by?->id);

            if ($invoice) {
                $this->allocate($payment, $invoice, min($amount, $this->toPaymentCurrency($payment, $invoice, (float) $invoice->balance)), $by, $automatic);
            } else {
                $this->autoMatch($payment, $by);
            }

            return $payment->refresh();
        });
    }

    /** Rapproche tout ou partie d'un encaissement (montant dans la devise de l'encaissement) d'une facture. */
    public function allocate(Payment $payment, Invoice $invoice, float $amount, ?User $by, bool $automatic = false): PaymentAllocation
    {
        $amount = round($amount, 2);
        if (! in_array($invoice->type, Invoice::REVENUE_TYPES, true) || ! in_array($invoice->status, ['issued', 'partially_paid'], true)) {
            throw ValidationException::withMessages(['invoice' => 'Cette facture n\'attend pas de paiement.']);
        }
        if ($payment->client_id && $payment->client_id !== $invoice->client_id) {
            throw ValidationException::withMessages(['invoice' => 'Cette facture appartient à un autre client que l\'encaissement.']);
        }
        if ($amount <= 0 || $amount > $payment->unallocated() + 0.005) {
            throw ValidationException::withMessages(['amount' => 'Le montant dépasse le solde non rapproché de l\'encaissement ('.money($payment->unallocated(), $payment->currency, 'fr').').']);
        }
        $invoiceAmount = $this->toInvoiceCurrency($payment, $invoice, $amount);
        if ($invoiceAmount > (float) $invoice->balance + 0.01) {
            throw ValidationException::withMessages(['amount' => 'Le montant dépasse le reste à payer de la facture ('.money($invoice->balance, $invoice->currency, 'fr').').']);
        }
        $invoiceAmount = min($invoiceAmount, (float) $invoice->balance); // écart d'arrondi de conversion

        return DB::transaction(function () use ($payment, $invoice, $amount, $invoiceAmount, $by, $automatic) {
            $allocation = $payment->allocations()->create(['invoice_id' => $invoice->id, 'amount' => $amount, 'invoice_amount' => $invoiceAmount, 'user_id' => $by?->id, 'automatic' => $automatic]);
            if (! $payment->client_id) {
                $payment->client_id = $invoice->client_id;
            }
            $this->refreshPayment($payment);
            $this->invoices->refreshBalance($invoice->refresh());
            Audit::log('payment.allocated', $payment, ['invoice' => $invoice->number, 'amount' => $amount, 'automatic' => $automatic], $by?->id);

            return $allocation;
        });
    }

    public function unallocate(PaymentAllocation $allocation, User $by): void
    {
        DB::transaction(function () use ($allocation, $by) {
            $payment = $allocation->payment;
            $invoice = $allocation->invoice;
            $allocation->delete();
            $this->refreshPayment($payment);
            $this->invoices->refreshBalance($invoice->refresh());
            Audit::log('payment.unallocated', $payment, ['invoice' => $invoice->number, 'amount' => $allocation->amount], $by->id);
        });
    }

    /**
     * Rapprochement automatique : si la référence ou la note de l'encaissement cite exactement une facture
     * en attente de paiement, l'encaissement lui est affecté (dans la limite du reste à payer).
     */
    public function autoMatch(Payment $payment, ?User $by): ?PaymentAllocation
    {
        $haystack = strtoupper(($payment->external_reference ?? '').' '.($payment->notes ?? ''));
        if (! preg_match_all('/FAC-\d{4}-\d{3,}/', $haystack, $m)) {
            return null;
        }
        $candidates = Invoice::query()->receivable()->whereIn('number', array_unique($m[0]))
            ->when($payment->client_id, fn ($q) => $q->where('client_id', $payment->client_id))->get();
        if ($candidates->count() !== 1) {
            return null;
        }
        $invoice = $candidates->first();
        $amount = min($payment->unallocated(), $this->toPaymentCurrency($payment, $invoice, (float) $invoice->balance));

        return $amount > 0 ? $this->allocate($payment, $invoice, $amount, $by, true) : null;
    }

    /**
     * Taux de rapprochement automatique sur une période : part des encaissements reçus (hors remboursements)
     * rapprochés sans intervention humaine (paiement en ligne ou référence de facture reconnue).
     *
     * @return array{total: int, automatic: int, rate: float|null}
     */
    public function autoMatchRate(string $from, string $to): array
    {
        $base = Payment::query()->whereDate('received_on', '>=', $from)->whereDate('received_on', '<=', $to)->where('amount', '>', 0);
        $total = (clone $base)->count();
        $auto = (clone $base)->whereHas('allocations', fn ($q) => $q->where('automatic', true))->count();

        return ['total' => $total, 'automatic' => $auto, 'rate' => $total ? round($auto / $total * 100, 1) : null];
    }

    /** Factures du client en attente de paiement, la plus ancienne d'abord : propositions pour le rapprochement. */
    public function candidates(Payment $payment): Collection
    {
        return Invoice::query()->receivable()
            ->when($payment->client_id, fn ($q) => $q->where('client_id', $payment->client_id))
            ->with('client')->orderBy('issued_on')->limit(50)->get();
    }

    private function refreshPayment(Payment $payment): void
    {
        $allocated = round((float) $payment->allocations()->sum('amount'), 2);
        $payment->forceFill([
            'allocated' => $allocated,
            'status' => $allocated <= 0 ? 'unmatched' : ($allocated >= (float) $payment->amount - 0.005 ? 'matched' : 'partial'),
        ])->save();
    }

    /** Convertit un montant de l'encaissement dans la devise de la facture, au taux de l'encaissement. */
    private function toInvoiceCurrency(Payment $payment, Invoice $invoice, float $amount): float
    {
        if ($payment->currency === $invoice->currency) {
            return $amount;
        }
        $rate = $this->rate($payment);

        return round($payment->currency === 'CDF' ? $amount / $rate : $amount * $rate, 2);
    }

    private function toPaymentCurrency(Payment $payment, Invoice $invoice, float $amount): float
    {
        if ($payment->currency === $invoice->currency) {
            return round($amount, 2);
        }
        $rate = $this->rate($payment);

        return round($payment->currency === 'CDF' ? $amount * $rate : $amount / $rate, 2);
    }

    private function rate(Payment $payment): float
    {
        $rate = (float) ($payment->exchange_rate ?: ExchangeRate::rateOn($payment->received_on));
        if ($rate <= 0) {
            throw ValidationException::withMessages(['currency' => 'Aucun taux de change n\'est connu pour la date de l\'encaissement : la conversion est impossible.']);
        }

        return $rate;
    }
}
