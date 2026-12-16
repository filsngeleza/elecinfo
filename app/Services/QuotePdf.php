<?php

namespace App\Services;

use App\Models\Quote;
use Barryvdh\DomPDF\Facade\Pdf;

/** Devis PDF à la charte ELECINFO (M03 « Génération de devis PDF »). */
class QuotePdf
{
    public function render(Quote $quote): string
    {
        $quote->loadMissing(['items', 'client.contacts', 'creator']);
        $locale = $quote->client->locale ?: 'fr';
        $previous = app()->getLocale();
        app()->setLocale($locale);
        try {
            // Cache des polices de dompdf : dossier inscriptible, créé au besoin (premier rendu sur un serveur neuf).
            $fontCache = storage_path('app/dompdf');
            if (! is_dir($fontCache)) {
                mkdir($fontCache, 0755, true);
            }
            $logo = 'data:image/png;base64,'.base64_encode((string) file_get_contents(resource_path('pdf/logo.png')));

            return Pdf::loadView('pdf.quote', ['q' => $quote, 'company' => company(), 'logo' => $logo, 'fontDir' => resource_path('fonts')])
                ->setPaper('a4')
                ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'fontDir' => $fontCache, 'fontCache' => $fontCache, 'chroot' => [resource_path('fonts'), public_path('brand')]])
                ->output();
        } finally {
            app()->setLocale($previous);
        }
    }

    public function filename(Quote $quote): string
    {
        return 'ELECINFO_'.str_replace(' ', '_', $quote->displayNumber()).'.pdf';
    }
}
