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

            $quote->loadMissing('quoteRequest.simulation');
            $kit = \App\Support\SolarKit::parse($quote->title);
            if ($kit) {
                $kit['production_kwh'] = \App\Support\SolarKit::dailyProduction($kit['peak_kwc']);
                $kit['consumption_kwh'] = data_get($quote->quoteRequest?->simulation?->results, 'daily_kwh');
                $kit['autonomy_days'] = data_get($quote->quoteRequest?->simulation?->results, 'autonomy_days');
            }
            $depositPct = max(0, min(100, (float) settings('quote_deposit_pct', 60)));
            $schedule = (float) $quote->total > 0 && $depositPct > 0 && $depositPct < 100 ? [
                ['label' => __('Acompte à la commande'), 'pct' => $depositPct, 'amount' => round((float) $quote->total * $depositPct / 100, 2)],
                ['label' => __('Solde à la mise en service'), 'pct' => 100 - $depositPct, 'amount' => round((float) $quote->total - round((float) $quote->total * $depositPct / 100, 2), 2)],
            ] : [];
            $hasDiscount = $quote->items->contains(fn ($i) => (float) $i->discount_pct > 0);

            return Pdf::loadView('pdf.quote', ['q' => $quote, 'company' => company(), 'logo' => $logo, 'fontDir' => resource_path('fonts'), 'kit' => $kit, 'schedule' => $schedule, 'hasDiscount' => $hasDiscount])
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
