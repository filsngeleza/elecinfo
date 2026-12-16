<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Notifications\RequestReceived;
use App\Services\LeadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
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

    public function store(Request $request, LeadService $leads): RedirectResponse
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

        $client = $leads->findOrCreateClient([...$data, 'locale' => app()->getLocale()], 'web', $request->user());
        $label = self::subjects()[$data['subject']];
        $leads->logInteraction($client, 'Message du site : '.$label, $data['message']);
        $leads->alertStaff('crm.view_all', 'Nouveau message : '.$label, $client->name.' · '.\Illuminate\Support\Str::limit($data['message'], 140), url('/admin/clients/'.$client->id));
        if (! empty($data['email'])) {
            Notification::route('mail', $data['email'])->notify(new RequestReceived('contact', null, app()->getLocale()));
        }

        return redirect()->to(lroute('thanks'))->with('thanks', ['kind' => 'contact']);
    }
}
