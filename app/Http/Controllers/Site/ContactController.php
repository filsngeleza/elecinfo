<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\ContactMessageService;
use App\Services\SpamFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ContactController extends Controller
{
    public const SUBJECTS = ['info', 'commercial', 'support', 'partenariat', 'candidature', 'autre'];

    public static function subjects(): array
    {
        return ['info' => __('Demande d\'information'), 'commercial' => __('Question commerciale'), 'support' => __('Suivi d\'une demande en cours'), 'partenariat' => __('Partenariat ou fournisseur'), 'candidature' => __('Candidature'), 'autre' => __('Autre')];
    }

    public function create(Request $request): View
    {
        return view('site.contact', ['subject' => in_array($request->query('sujet'), self::SUBJECTS, true) ? $request->query('sujet') : 'info']);
    }

    public function store(Request $request, SpamFilter $filter, ContactMessageService $messages): RedirectResponse
    {
        if (filled($request->input('website'))) {
            return redirect()->to(lroute('thanks'));
        }
        $data = $request->validate([
            'subject' => ['required', Rule::in(self::SUBJECTS)],
            'name' => ['required', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:160'],
            'email' => ['required_without:phone', 'nullable', 'email:rfc', 'max:160'],
            'phone' => ['required_without:email', 'nullable', 'string', 'regex:/^[+0-9\s().-]{8,20}$/'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'privacy' => ['accepted'],
        ], [], ['name' => __('nom'), 'message' => __('message'), 'phone' => __('téléphone'), 'privacy' => __('politique de confidentialité')]);

        $data['locale'] = app()->getLocale();

        // Un compte à l'adresse e-mail vérifiée n'est pas filtré ; les autres messages passent par le filtre.
        $token = $request->input('form_token');
        $reasons = $request->user()?->hasVerifiedEmail() ? [] : $filter->check($data, is_string($token) ? $token : null);
        if ($reasons) {
            $messages->block($data, $reasons, $request->ip());
        } else {
            $messages->deliver($data, $request->user());
        }

        // Même réponse dans les deux cas : un robot ne sait pas qu'il a été filtré.
        return redirect()->to(lroute('thanks'))->with('thanks', ['kind' => 'contact']);
    }
}
