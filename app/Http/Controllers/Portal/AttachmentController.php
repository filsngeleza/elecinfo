<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Téléchargement contrôlé des pièces jointes privées : client propriétaire ou personnel habilité. */
class AttachmentController extends Controller
{
    public function show(Request $request, Attachment $attachment): StreamedResponse
    {
        $user = $request->user();
        $owner = $attachment->attachable;
        abort_unless($owner, 404);

        $allowed = $user->is_staff
            ? ($owner instanceof \App\Models\Ticket
                ? $user->can('tickets.view_all') || ($user->can('tickets.view') && $owner->technicians()->whereKey($user->id)->exists())
                : $user->can('quote_requests.view'))
            : ($user->client_id && $user->client_id === ($owner->client_id ?? null));
        abort_unless($allowed, 404);

        if ($user->is_staff) {
            Audit::log('attachment.download', $attachment, ['name' => $attachment->original_name]);
        }

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
