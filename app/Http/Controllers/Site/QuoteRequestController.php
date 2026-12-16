<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\QuoteRequest;
use App\Models\Sequence;
use App\Notifications\RequestReceived;
use App\Services\AttachmentStore;
use App\Services\LeadService;
use App\Support\QuoteForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QuoteRequestController extends Controller
{
    public function create(Request $request): View
    {
        $domains = collect(config('elecinfo.domains'))->keys()->all();
        $domain = in_array($request->query('domaine'), $domains, true) ? $request->query('domaine') : old('domain');

        return view('site.forms.quote', [
            'domain' => $domain,
            'fields' => QuoteForm::fields(),
            'product' => $request->query('produit'),
        ]);
    }

    public function store(Request $request, LeadService $leads, AttachmentStore $store): RedirectResponse
    {
        if (filled($request->input('website'))) {
            return redirect()->to(lroute('thanks')); // pot de miel anti-robots
        }

        $domains = array_keys(config('elecinfo.domains'));
        $request->validate(['domain' => ['required', Rule::in($domains)]]);
        $domain = $request->input('domain');

        $data = $request->validate([
            'domain' => ['required', Rule::in($domains)],
            ...QuoteForm::rules($domain),
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'timeline' => ['nullable', Rule::in(array_keys(QuoteForm::timelines()))],
            'budget_range' => ['nullable', Rule::in(array_keys(QuoteForm::budgets()))],
            'site_address' => ['nullable', 'string', 'max:255'],
            'commune' => ['nullable', 'string', Rule::in([...QuoteForm::COMMUNES, 'Autre'])],
            'preferred_visit_date' => ['nullable', 'date', 'after_or_equal:today', 'before:+6 months'],
            'preferred_contact' => ['required', Rule::in(['phone', 'whatsapp', 'email'])],
            'name' => ['required', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'required_if:preferred_contact,email', 'email:rfc', 'max:160'],
            'phone' => ['required', 'string', 'regex:/^[+0-9\s().-]{8,20}$/'],
            'files' => ['nullable', 'array', 'max:'.config('elecinfo.uploads.max_files')],
            'files.*' => ['file', 'max:'.config('elecinfo.uploads.max_kb'), 'mimes:'.implode(',', config('elecinfo.uploads.mimes'))],
            'privacy' => ['accepted'],
            'marketing_consent' => ['nullable', 'boolean'],
        ], [], $this->attributeNames());

        $qr = DB::transaction(function () use ($request, $data, $leads, $store, $domain) {
            $client = $leads->findOrCreateClient([...$data, 'locale' => app()->getLocale()], 'web', $request->user());
            $qr = QuoteRequest::query()->create([
                'reference' => Sequence::next('quote_request', 'DMD'),
                'client_id' => $client->id,
                'user_id' => $request->user()?->id,
                'domain' => $domain,
                'source' => $request->user() ? 'portal' : 'web',
                'answers' => $data['answers'] ?? [],
                'description' => $data['description'],
                'site_address' => $data['site_address'] ?? null,
                'commune' => $data['commune'] ?? null,
                'timeline' => $data['timeline'] ?? null,
                'budget_range' => $data['budget_range'] ?? null,
                'preferred_visit_date' => $data['preferred_visit_date'] ?? null,
                'preferred_contact' => $data['preferred_contact'],
                'locale' => app()->getLocale(),
                'ip' => $request->ip(),
            ]);
            foreach ($request->file('files', []) as $file) {
                $store->store($file, $qr, $request->user()?->id);
            }
            $leads->logInteraction($client, 'Demande de devis '.$qr->reference.' ('.domain_label($domain, true, 'fr').')', $data['description'], $qr);

            return $qr;
        });

        $leads->alertStaff('quote_requests.manage', 'Nouvelle demande de devis '.$qr->reference, domain_label($domain, false, 'fr').' · '.$qr->client->name, url('/admin/quote-requests/'.$qr->id));
        if ($qr->client->email) {
            Notification::route('mail', $qr->client->email)->notify(new RequestReceived('quote', $qr->reference, app()->getLocale()));
        }

        return redirect()->to(lroute('thanks'))->with('thanks', ['kind' => 'quote', 'reference' => $qr->reference]);
    }

    private function attributeNames(): array
    {
        return [
            'domain' => __('domaine'), 'description' => __('description du besoin'), 'name' => __('nom'), 'phone' => __('téléphone'),
            'email' => __('e-mail'), 'files.*' => __('fichier'), 'privacy' => __('politique de confidentialité'),
            'preferred_visit_date' => __('date de visite souhaitée'),
        ];
    }
}
