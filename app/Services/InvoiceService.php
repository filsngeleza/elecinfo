<?php

namespace App\Services;

use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\InvoiceDepositDeduction;
use App\Models\Project;
use App\Models\Quote;
use App\Models\Sequence;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Facturation (M08).
 * - Pro forma numérotées à part (PRO-), hors chiffre d'affaires et sans créance.
 * - Factures d'acompte et définitives numérotées en continu (FAC-), figées à l'émission.
 * - La facture définitive déduit automatiquement les acomptes encaissés sur le même devis ou projet.
 * - Une facture émise ne se corrige que par un avoir (AV-), qui réduit la créance.
 * - Chaque document conserve le taux de change en vigueur à sa date d'émission.
 */
class InvoiceService
{
    /** Crée une facture (brouillon) depuis un devis, sans ressaisie des lignes. */
    public function fromQuote(Quote $quote, string $type, User $by, ?float $depositPct = null): Invoice
    {
        if (! in_array($type, ['proforma', 'deposit', 'final'], true)) {
            throw ValidationException::withMessages(['type' => 'Type de facture inconnu.']);
        }
        $allowed = $type === 'proforma' ? ['approved', 'sent', 'accepted', 'converted'] : ['accepted', 'converted'];
        if (! in_array($quote->status, $allowed, true)) {
            throw ValidationException::withMessages(['quote' => $type === 'proforma'
                ? 'Une pro forma se prépare à partir d\'un devis validé.'
                : 'Seul un devis accepté par le client peut être facturé.']);
        }
        if ($type === 'final' && Invoice::query()->where('quote_id', $quote->id)->where('type', 'final')->where('status', '!=', 'cancelled')->exists()) {
            throw ValidationException::withMessages(['quote' => 'Ce devis a déjà une facture définitive.']);
        }

        $quote->loadMissing(['items', 'quoteRequest']);
        $project = Project::query()->where('quote_id', $quote->id)->first();

        return DB::transaction(function () use ($quote, $type, $by, $depositPct, $project) {
            $invoice = Invoice::query()->create([
                'type' => $type,
                'status' => 'draft',
                'client_id' => $quote->client_id,
                'quote_id' => $quote->id,
                'project_id' => $project?->id,
                'title' => $quote->title,
                'domain' => $quote->quoteRequest?->domain,
                'currency' => $quote->currency,
                'tax_rate' => $quote->tax_rate,
                'created_by' => $by->id,
            ]);

            if ($type === 'deposit') {
                $pct = max(1, min(100, $depositPct ?? (float) settings('quote_deposit_pct', 60)));
                $invoice->items()->create([
                    'description' => 'Acompte de '.rtrim(rtrim(number_format($pct, 2, ',', ''), '0'), ',').' % sur le devis '.$quote->displayNumber(),
                    'quantity' => 1, 'unit' => 'forfait',
                    'unit_price' => round((float) $quote->subtotal * $pct / 100, 2),
                    'position' => 1,
                ]);
            } else {
                foreach ($quote->items as $item) {
                    $invoice->items()->create($item->only(['description', 'quantity', 'unit', 'unit_price', 'discount_pct', 'position']));
                }
            }
            $this->recalculate($invoice);
            Audit::log('invoice.created', $invoice, ['type' => $type, 'quote' => $quote->displayNumber()], $by->id);

            return $invoice->refresh();
        });
    }

    /** Facture définitive à partir d'une pro forma émise (mêmes lignes). */
    public function fromProforma(Invoice $proforma, User $by): Invoice
    {
        if ($proforma->type !== 'proforma' || $proforma->isDraft()) {
            throw ValidationException::withMessages(['invoice' => 'Seule une pro forma émise peut être transformée en facture.']);
        }

        return DB::transaction(function () use ($proforma, $by) {
            $invoice = $proforma->replicate(['number', 'status', 'issued_on', 'due_on', 'issued_at', 'issued_by', 'exchange_rate', 'subtotal', 'discount_total', 'tax_total', 'total', 'deposits_deducted', 'paid_total', 'credited_total', 'balance']);
            $invoice->fill(['type' => 'final', 'status' => 'draft', 'created_by' => $by->id])->save();
            foreach ($proforma->items as $item) {
                $invoice->items()->create($item->only(['description', 'quantity', 'unit', 'unit_price', 'discount_pct', 'position']));
            }
            $this->recalculate($invoice);
            Audit::log('invoice.created', $invoice, ['type' => 'final', 'proforma' => $proforma->number], $by->id);

            return $invoice->refresh();
        });
    }

    /** Recalcule les totaux d'un brouillon (et l'aperçu des acomptes à déduire pour une facture définitive). */
    public function recalculate(Invoice $invoice): Invoice
    {
        if (! $invoice->isDraft()) {
            return $invoice;
        }
        $invoice->load('items');
        $gross = 0.0;
        $net = 0.0;
        foreach ($invoice->items as $item) {
            $gross += (float) $item->quantity * (float) $item->unit_price;
            $net += (float) $item->line_total;
        }
        $net = round($net, 2);
        $tax = round($net * (float) $invoice->tax_rate / 100, 2);
        $total = round($net + $tax, 2);
        $deposits = $invoice->type === 'final' ? min($total, array_sum(array_column($this->availableDeposits($invoice), 'amount'))) : 0.0;

        $invoice->forceFill([
            'subtotal' => $net,
            'discount_total' => round($gross - $net, 2),
            'tax_total' => $tax,
            'total' => $total,
            'deposits_deducted' => round($deposits, 2),
            'balance' => in_array($invoice->type, Invoice::REVENUE_TYPES, true) ? round($total - $deposits, 2) : 0,
        ])->saveQuietly();

        return $invoice;
    }

    /**
     * Acomptes encaissés et pas encore déduits, sur le même devis ou le même projet, dans la même devise.
     *
     * @return list<array{invoice: Invoice, amount: float}>
     */
    public function availableDeposits(Invoice $invoice): array
    {
        if (! $invoice->quote_id && ! $invoice->project_id) {
            return [];
        }
        $deposits = Invoice::query()
            ->where('type', 'deposit')->whereNotIn('status', ['draft', 'cancelled'])
            ->where('currency', $invoice->currency)->where('client_id', $invoice->client_id)
            ->where(fn ($q) => $q->when($invoice->quote_id, fn ($q) => $q->orWhere('quote_id', $invoice->quote_id))
                ->when($invoice->project_id, fn ($q) => $q->orWhere('project_id', $invoice->project_id)))
            ->orderBy('issued_on')->get();

        $out = [];
        foreach ($deposits as $d) {
            $already = (float) InvoiceDepositDeduction::query()->where('deposit_invoice_id', $d->id)
                ->where('invoice_id', '!=', $invoice->id)->sum('amount');
            $left = round((float) $d->paid_total - $already, 2);
            if ($left > 0) {
                $out[] = ['invoice' => $d, 'amount' => $left];
            }
        }

        return $out;
    }

    /** Émet le document : numéro définitif, taux de change figé, acomptes déduits, échéance. Le document n'est plus modifiable. */
    /**
     * Séparation des tâches (M20) : un document préparé à la main est émis par une autre personne que son auteur.
     * Les émissions automatiques (avoir d'un retour accepté, facture d'une commande en ligne) ne passent pas par ce contrôle.
     */
    public function assertSeparation(Invoice $invoice, User $by): void
    {
        if ($invoice->created_by && $invoice->created_by === $by->id && ! $by->hasRole('super_admin')) {
            throw ValidationException::withMessages(['issued_by' => 'Séparation des tâches : ce document doit être émis par une autre personne que celle qui l\'a préparé.']);
        }
    }

    public function issue(Invoice $invoice, ?User $by, ?string $issuedOn = null): Invoice
    {
        if (! $invoice->isDraft()) {
            throw ValidationException::withMessages(['status' => 'Ce document est déjà émis.']);
        }
        $this->recalculate($invoice);
        if ($invoice->items->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'La facture ne contient aucune ligne.']);
        }
        if ((float) $invoice->total <= 0) {
            throw ValidationException::withMessages(['items' => 'Le montant de la facture doit être positif.']);
        }
        $date = $issuedOn ?? today(config('elecinfo.timezone'))->toDateString();
        $rate = ExchangeRate::rateOn($date);
        if ($invoice->currency !== 'USD' && $rate === null) {
            throw ValidationException::withMessages(['exchange_rate' => 'Aucun taux de change USD/CDF n\'est enregistré à cette date : saisissez-le avant d\'émettre une facture en CDF.']);
        }
        if ($invoice->isCreditNote()) {
            $this->assertCreditCapacity($invoice->original, (float) $invoice->total, $invoice->currency);
        }

        DB::transaction(function () use ($invoice, $by, $date, $rate) {
            $deductions = $invoice->type === 'final' ? $this->availableDeposits($invoice) : [];
            $left = (float) $invoice->total;
            $deducted = 0.0;
            foreach ($deductions as $d) {
                $amount = round(min($d['amount'], $left), 2);
                if ($amount <= 0) {
                    break;
                }
                $invoice->depositDeductions()->create(['deposit_invoice_id' => $d['invoice']->id, 'amount' => $amount]);
                $left -= $amount;
                $deducted += $amount;
            }

            $invoice->update([
                'number' => $this->numberFor($invoice->type),
                'status' => 'issued',
                'issued_on' => $date,
                'issued_at' => now(),
                'issued_by' => $by?->id, // null : émise automatiquement (commande de la boutique)
                'due_on' => $invoice->due_on ?? Carbon::parse($date)->addDays((int) settings('invoice_payment_days', 30)),
                'exchange_rate' => $rate,
                'deposits_deducted' => round($deducted, 2),
                'balance' => in_array($invoice->type, Invoice::REVENUE_TYPES, true) ? round((float) $invoice->total - $deducted, 2) : 0,
            ]);

            if ($invoice->isCreditNote()) {
                $original = $invoice->original()->lockForUpdate()->first();
                $original->update(['credited_total' => round((float) $original->credited_total + (float) $invoice->total, 2)]);
                $this->refreshBalance($original);
            } else {
                $this->refreshBalance($invoice);
            }
            Audit::log('invoice.issued', $invoice, ['number' => $invoice->number, 'total' => $invoice->total, 'currency' => $invoice->currency, 'rate' => $rate], $by?->id);
        });

        return $invoice->refresh();
    }

    /** Avoir sur une facture émise : montant TTC, émis immédiatement, il réduit la créance du client. */
    public function creditNote(Invoice $original, float $amount, string $reason, User $by): Invoice
    {
        if (! in_array($original->type, Invoice::REVENUE_TYPES, true) || $original->isDraft() || $original->status === 'cancelled') {
            throw ValidationException::withMessages(['invoice' => 'Un avoir ne peut porter que sur une facture émise.']);
        }
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Le motif de l\'avoir est obligatoire.']);
        }
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Le montant de l\'avoir doit être positif.']);
        }
        $this->assertCreditCapacity($original, $amount, $original->currency);

        return DB::transaction(function () use ($original, $amount, $reason, $by) {
            $rate = (float) $original->tax_rate;
            $ht = round($amount / (1 + $rate / 100), 2);
            $credit = Invoice::query()->create([
                'type' => 'credit_note', 'status' => 'draft', 'client_id' => $original->client_id,
                'quote_id' => $original->quote_id, 'project_id' => $original->project_id, 'invoice_id' => $original->id,
                'title' => 'Avoir sur la facture '.$original->number, 'domain' => $original->domain,
                'currency' => $original->currency, 'tax_rate' => $rate, 'reason' => $reason, 'created_by' => $by->id,
            ]);
            $credit->items()->create(['description' => 'Avoir sur la facture '.$original->number.' : '.$reason, 'quantity' => 1, 'unit' => 'forfait', 'unit_price' => $ht, 'position' => 1]);
            $this->recalculate($credit);
            // Le montant TTC demandé fait foi : l'arrondi éventuel est porté par la TVA.
            $credit->forceFill(['tax_total' => round($amount - $ht, 2), 'total' => $amount])->saveQuietly();

            return $this->issue($credit, $by);
        });
    }

    /** Recalcule payé, reste à payer, statut et échéances d'une facture émise. */
    public function refreshBalance(Invoice $invoice): Invoice
    {
        if ($invoice->isDraft() || ! in_array($invoice->type, Invoice::REVENUE_TYPES, true)) {
            return $invoice;
        }
        $paid = round((float) $invoice->allocations()->sum('invoice_amount'), 2);
        $balance = round($invoice->amountDue() - $paid - (float) $invoice->credited_total, 2);
        $status = $balance <= 0 ? 'paid' : ($paid > 0 ? 'partially_paid' : 'issued');
        $wasPaid = $invoice->status === 'paid';
        $invoice->update(['paid_total' => $paid, 'balance' => $balance, 'status' => $status]);
        if ($status === 'paid' && ! $wasPaid) {
            event('invoice.paid', [$invoice]); // M06 : la commande de la boutique passe « payée »
        }

        // Échéances couvertes dans l'ordre chronologique par les paiements et avoirs.
        $covered = $paid + (float) $invoice->credited_total;
        foreach ($invoice->schedules()->get() as $s) {
            $amount = (float) $s->amount;
            $s->update(['status' => $covered >= $amount - 0.005 ? 'paid' : ($covered > 0 ? 'partial' : 'pending')]);
            $covered = max(0, $covered - $amount);
        }

        return $invoice;
    }

    /**
     * Plan de paiement en plusieurs échéances. La somme des échéances doit égaler le montant à encaisser.
     *
     * @param  list<array{label: string, due_on: string, amount: float|string}>  $rows
     */
    public function setSchedule(Invoice $invoice, array $rows, User $by): void
    {
        if (! in_array($invoice->type, Invoice::REVENUE_TYPES, true) || $invoice->status === 'cancelled') {
            throw ValidationException::withMessages(['schedules' => 'Un échéancier ne s\'applique qu\'à une facture d\'acompte ou définitive.']);
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['schedules' => 'Ajoutez au moins une échéance.']);
        }
        $this->recalculate($invoice);
        $sum = round(array_sum(array_map(fn ($r) => (float) $r['amount'], $rows)), 2);
        $due = $invoice->isDraft() ? round((float) $invoice->total - (float) $invoice->deposits_deducted, 2) : $invoice->amountDue();
        if (abs($sum - $due) > 0.01) {
            throw ValidationException::withMessages(['schedules' => 'La somme des échéances ('.number_format($sum, 2, ',', ' ').') doit égaler le montant à encaisser ('.number_format($due, 2, ',', ' ').').']);
        }
        DB::transaction(function () use ($invoice, $rows, $by) {
            $invoice->schedules()->delete();
            foreach (array_values($rows) as $i => $r) {
                if (empty($r['due_on'])) {
                    throw ValidationException::withMessages(['schedules' => 'Chaque échéance doit avoir une date.']);
                }
                $invoice->schedules()->create(['label' => $r['label'] ?: 'Échéance '.($i + 1), 'due_on' => $r['due_on'], 'amount' => round((float) $r['amount'], 2), 'position' => $i]);
            }
            $this->refreshBalance($invoice);
            Audit::log('invoice.schedule', $invoice, ['count' => count($rows)], $by->id);
        });
    }

    /** Chiffre d'affaires HT porté par une facture (net des acomptes déjà comptés ; négatif pour un avoir). */
    public function revenueHt(Invoice $invoice): float
    {
        if ($invoice->type === 'proforma' || $invoice->isDraft() || $invoice->status === 'cancelled' || (float) $invoice->total == 0.0) {
            return 0.0;
        }
        $ratio = (float) $invoice->subtotal / (float) $invoice->total;
        $ht = $invoice->isCreditNote() ? -(float) $invoice->subtotal : ((float) $invoice->total - (float) $invoice->deposits_deducted) * $ratio;

        return round($ht, 2);
    }

    private function assertCreditCapacity(?Invoice $original, float $amount, string $currency): void
    {
        if (! $original) {
            throw ValidationException::withMessages(['invoice' => 'Un avoir doit être lié à une facture.']);
        }
        $capacity = round($original->amountDue() - (float) $original->credited_total, 2);
        if ($amount > $capacity + 0.005) {
            throw ValidationException::withMessages(['amount' => 'L\'avoir dépasse le montant restant de la facture ('.money($capacity, $currency, 'fr').').']);
        }
    }

    private function numberFor(string $type): string
    {
        return match ($type) {
            'proforma' => Sequence::next('proforma', 'PRO'),
            'credit_note' => Sequence::next('credit_note', 'AV'),
            default => Sequence::next('invoice', 'FAC'),
        };
    }
}
