<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\CampaignRecipient;
use App\Services\CampaignService;
use Illuminate\Http\RedirectResponse;

/** Désinscription en un clic depuis une campagne (lien signé), effective immédiatement (M17). */
class UnsubscribeController extends Controller
{
    public function __invoke(CampaignRecipient $recipient, CampaignService $campaigns): RedirectResponse
    {
        $campaigns->unsubscribe($recipient);
        $l = $recipient->campaign?->locale ?: 'fr';

        return redirect()->to(route($l.'.home'))->with('status', __('Vous êtes désinscrit : vous ne recevrez plus nos informations commerciales.', [], $l));
    }
}
