<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Popup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/** Statistiques des pop-up publicitaires : affichages et clics, sans cookie ni donnée personnelle. */
class PopupController extends Controller
{
    public function click(Popup $popup): RedirectResponse
    {
        abort_unless($popup->cta_url, 404);
        if ($popup->isPublished()) {
            $popup->timestamps = false; // la clé d'affichage côté navigateur dépend de updated_at
            $popup->increment('clicks_count');
        }

        // Destination saisie dans le back-office uniquement (pas de redirection ouverte).
        return redirect()->away(str_starts_with($popup->cta_url, '/') ? url($popup->cta_url) : $popup->cta_url);
    }

    public function view(Popup $popup): Response
    {
        if ($popup->isPublished()) {
            $popup->timestamps = false;
            $popup->increment('views_count');
        }

        return response()->noContent();
    }
}
