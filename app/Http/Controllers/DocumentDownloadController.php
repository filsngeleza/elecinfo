<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Services\Audit;
use App\Support\DocumentAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Téléchargement d'un document (M16). Un accès refusé renvoie 403 et il est journalisé ;
 * la consultation d'un document sensible (contrat, administratif, dossier sensible) est journalisée.
 */
class DocumentDownloadController extends Controller
{
    public function __invoke(Request $request, Document $document, ?DocumentVersion $version = null): StreamedResponse
    {
        $user = $request->user();
        if (! DocumentAccess::canView($user, $document)) {
            Audit::log('document.denied', $document, ['title' => $document->title]);
            abort(403);
        }

        $version ??= $document->latestVersion;
        abort_unless($version && $version->document_id === $document->id, 404);

        if ($document->isSensitive() || ! $user->is_staff) {
            Audit::log('document.view', $document, ['version' => $version->version]);
        }

        return Storage::disk($version->disk)->download($version->path, $version->original_name, [
            'Content-Type' => $version->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
