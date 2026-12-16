<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use App\Notifications\NewsletterConfirm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** Lettre d'information avec double consentement (inscription puis confirmation par e-mail). */
class NewsletterController extends Controller
{
    public function subscribe(Request $request): RedirectResponse
    {
        if (filled($request->input('website'))) {
            return back();
        }
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:160'], 'consent' => ['accepted']]);
        $email = mb_strtolower(trim($data['email']));

        $sub = NewsletterSubscriber::query()->firstOrNew(['email' => $email]);
        if (! $sub->exists || $sub->unsubscribed_at) {
            $sub->fill(['locale' => app()->getLocale(), 'consented_at' => now(), 'consent_ip' => $request->ip(), 'unsubscribed_at' => null, 'confirmed_at' => null, 'token' => Str::random(48)])->save();
        }
        if (! $sub->confirmed_at) {
            Notification::route('mail', $email)->notify(new NewsletterConfirm($sub));
        }

        // Réponse identique que l'adresse soit connue ou non (pas de divulgation).
        return redirect()->to(lroute('thanks'))->with('thanks', ['kind' => 'newsletter']);
    }

    public function confirm(string $token): RedirectResponse
    {
        $sub = NewsletterSubscriber::query()->where('token', $token)->firstOrFail();
        $sub->update(['confirmed_at' => $sub->confirmed_at ?? now()]);

        return redirect()->to(lroute('home'))->with('status', __('Votre inscription à la lettre d\'information est confirmée.'));
    }

    public function unsubscribe(string $token): RedirectResponse
    {
        $sub = NewsletterSubscriber::query()->where('token', $token)->firstOrFail();
        $sub->update(['unsubscribed_at' => now()]);

        return redirect()->to(lroute('home'))->with('status', __('Vous êtes désinscrit de la lettre d\'information.'));
    }
}
