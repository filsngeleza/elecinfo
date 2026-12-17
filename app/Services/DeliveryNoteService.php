<?php

namespace App\Services;

use App\Models\DeliveryNote;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\Sequence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Bons de livraison (M08) : liés à la commande (devis accepté ou bon de commande client) et à la facture. */
class DeliveryNoteService
{
    public function fromQuote(Quote $quote, User $by, ?Invoice $invoice = null): DeliveryNote
    {
        if (! in_array($quote->status, ['accepted', 'converted'], true)) {
            throw ValidationException::withMessages(['quote' => 'Un bon de livraison se prépare à partir d\'une commande (devis accepté).']);
        }
        $invoice ??= Invoice::query()->where('quote_id', $quote->id)->where('type', 'final')->where('status', '!=', 'draft')->latest('id')->first();

        return $this->build($quote->client_id, $quote->id, $invoice?->id, $quote->items, $quote->quoteRequest?->site_address, $by);
    }

    public function fromInvoice(Invoice $invoice, User $by): DeliveryNote
    {
        if (! in_array($invoice->type, ['final', 'proforma'], true)) {
            throw ValidationException::withMessages(['invoice' => 'Un bon de livraison se prépare à partir d\'une facture définitive ou d\'une pro forma.']);
        }

        return $this->build($invoice->client_id, $invoice->quote_id, $invoice->type === 'final' ? $invoice->id : null, $invoice->items, null, $by);
    }

    public function issue(DeliveryNote $note, User $by): DeliveryNote
    {
        if ($note->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Ce bon de livraison est déjà émis.']);
        }
        if (! $note->quote_id && blank($note->order_reference)) {
            throw ValidationException::withMessages(['order_reference' => 'Indiquez la commande : devis accepté ou référence du bon de commande du client.']);
        }
        if (! $note->items()->exists()) {
            throw ValidationException::withMessages(['items' => 'Le bon de livraison ne contient aucune ligne.']);
        }
        $note->update(['number' => Sequence::next('delivery_note', 'BL'), 'status' => 'issued']);
        Audit::log('delivery_note.issued', $note, ['number' => $note->number], $by->id);

        return $note;
    }

    public function markDelivered(DeliveryNote $note, string $receivedBy, string $date, User $by): DeliveryNote
    {
        if ($note->status !== 'issued') {
            throw ValidationException::withMessages(['status' => 'Seul un bon de livraison émis peut être marqué livré.']);
        }
        if (blank($receivedBy)) {
            throw ValidationException::withMessages(['received_by' => 'Indiquez qui a réceptionné la livraison.']);
        }
        $note->update(['status' => 'delivered', 'received_by' => $receivedBy, 'delivered_on' => $date]);
        Audit::log('delivery_note.delivered', $note, ['by' => $receivedBy], $by->id);

        return $note;
    }

    private function build(int $clientId, ?int $quoteId, ?int $invoiceId, iterable $items, ?string $address, User $by): DeliveryNote
    {
        return DB::transaction(function () use ($clientId, $quoteId, $invoiceId, $items, $address, $by) {
            $note = DeliveryNote::query()->create([
                'client_id' => $clientId, 'quote_id' => $quoteId, 'invoice_id' => $invoiceId,
                'delivery_address' => $address, 'status' => 'draft', 'created_by' => $by->id,
            ]);
            $pos = 0;
            foreach ($items as $item) {
                $note->items()->create(['description' => $item->description, 'quantity' => $item->quantity, 'unit' => $item->unit, 'position' => ++$pos]);
            }

            return $note;
        });
    }
}
