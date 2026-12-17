<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;

/** Rendu PDF à la charte ELECINFO (polices locales, aucune ressource distante, PHP désactivé). */
class BrandedPdf
{
    public static function render(string $view, array $data, ?string $locale = null): string
    {
        $previous = app()->getLocale();
        app()->setLocale($locale ?: 'fr');
        try {
            $fontCache = storage_path('app/dompdf');
            if (! is_dir($fontCache)) {
                mkdir($fontCache, 0755, true);
            }
            $logo = 'data:image/png;base64,'.base64_encode((string) file_get_contents(resource_path('pdf/logo.png')));

            return Pdf::loadView($view, ['company' => company(), 'logo' => $logo, 'fontDir' => resource_path('fonts'), ...$data])
                ->setPaper('a4')
                ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'fontDir' => $fontCache, 'fontCache' => $fontCache, 'chroot' => [resource_path('fonts'), public_path('brand')]])
                ->output();
        } finally {
            app()->setLocale($previous);
        }
    }
}
