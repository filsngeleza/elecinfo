<?php

namespace App\Services;

use App\Models\Ticket;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/** Rapport d'intervention au modèle ELECINFO (M13) : constat, travaux, matériel, temps, photos, signature du client. */
class InterventionReportPdf
{
    public function render(Ticket $ticket): string
    {
        $fontCache = storage_path('app/dompdf');
        if (! is_dir($fontCache)) {
            mkdir($fontCache, 0755, true);
        }
        $ticket->loadMissing(['client', 'site', 'technicians', 'usedMaterials', 'timeEntries.user']);
        $img = fn (?string $path, string $mime = 'image/png') => $path && Storage::disk('local')->exists($path)
            ? 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($path)) : null;
        $photos = $ticket->attachments()->where('mime', 'like', 'image/%')->latest()->limit(6)->get()
            ->map(fn ($a) => $img($a->path, $a->mime))->filter()->values();

        return Pdf::loadView('pdf.intervention-report', [
            't' => $ticket, 'company' => company(), 'photos' => $photos,
            'logo' => 'data:image/png;base64,'.base64_encode((string) file_get_contents(resource_path('pdf/logo.png'))),
            'signature' => $img($ticket->signature_path),
            'minutes' => (int) $ticket->timeEntries->sum('minutes'),
        ])->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'fontDir' => $fontCache, 'fontCache' => $fontCache])
            ->output();
    }

    public function filename(Ticket $ticket): string
    {
        return 'ELECINFO_rapport_'.$ticket->reference.'.pdf';
    }
}
