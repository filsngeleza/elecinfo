<?php

namespace App\Services;

use App\Models\DeliveryNote;
use App\Models\Invoice;
use App\Support\BrandedPdf;

/** Factures, pro forma, avoirs et bons de livraison au modèle ELECINFO (M08). */
class InvoicePdf
{
    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing(['items', 'client', 'original', 'schedules', 'depositDeductions.deposit', 'quote']);

        return BrandedPdf::render('pdf.invoice', ['inv' => $invoice], $invoice->client->locale);
    }

    public function filename(Invoice $invoice): string
    {
        return 'ELECINFO_'.$invoice->displayNumber().'.pdf';
    }

    public function renderDeliveryNote(DeliveryNote $note): string
    {
        $note->loadMissing(['items', 'client', 'quote', 'invoice']);

        return BrandedPdf::render('pdf.delivery-note', ['bl' => $note], $note->client->locale);
    }

    public function deliveryNoteFilename(DeliveryNote $note): string
    {
        return 'ELECINFO_'.$note->displayNumber().'.pdf';
    }
}
