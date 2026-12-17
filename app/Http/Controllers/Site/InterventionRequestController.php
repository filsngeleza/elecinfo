<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Notifications\RequestReceived;
use App\Services\AttachmentStore;
use App\Services\LeadService;
use App\Services\MessageService;
use App\Services\TicketService;
use App\Support\QuoteForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Demande de dépannage ou d'intervention en ligne (M04) : crée un ticket numéroté avec priorité et délai cible. */
class InterventionRequestController extends Controller
{
    public const URGENCY = ['urgent' => 'urgent', 'high' => 'high', 'normal' => 'normal', 'planned' => 'low'];

    public function create(Request $request): View
    {
        $domain = array_key_exists((string) $request->query('domaine'), config('elecinfo.domains')) ? $request->query('domaine') : null;

        return view('site.forms.intervention', ['domain' => $domain]);
    }

    public function store(Request $request, LeadService $leads, TicketService $tickets, AttachmentStore $store): RedirectResponse
    {
        if (filled($request->input('website'))) {
            return redirect()->to(lroute('thanks'));
        }

        $data = $request->validate([
            'domain' => ['required', Rule::in(array_keys(config('elecinfo.domains')))],
            'type' => ['required', Rule::in(['depannage', 'corrective', 'preventive', 'installation'])],
            'urgency' => ['required', Rule::in(array_keys(self::URGENCY))],
            'equipment' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'site_address' => ['required', 'string', 'max:255'],
            'commune' => ['required', 'string', Rule::in([...QuoteForm::COMMUNES, 'Autre'])],
            'name' => ['required', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'required_if:preferred_contact,email', 'email:rfc', 'max:160'],
            'phone' => ['required', 'string', 'regex:/^[+0-9\s().-]{8,20}$/'],
            'preferred_contact' => ['required', Rule::in(['phone', 'whatsapp', 'email'])],
            'files' => ['nullable', 'array', 'max:'.config('elecinfo.uploads.max_files')],
            'files.*' => ['file', 'max:'.config('elecinfo.uploads.max_kb'), 'mimes:'.implode(',', config('elecinfo.uploads.mimes'))],
            'privacy' => ['accepted'],
            'marketing_consent' => ['nullable', 'boolean'],
        ], [], ['description' => __('description de la panne'), 'site_address' => __('adresse du site'), 'phone' => __('téléphone'), 'name' => __('nom'), 'privacy' => __('politique de confidentialité')]);

        $ticket = DB::transaction(function () use ($request, $data, $leads, $tickets, $store) {
            $client = $leads->findOrCreateClient([...$data, 'locale' => app()->getLocale()], 'web', $request->user());
            $ticket = $tickets->create([
                'client_id' => $client->id,
                'user_id' => $request->user()?->id,
                'domain' => $data['domain'],
                'type' => $data['type'],
                'priority' => self::URGENCY[$data['urgency']],
                'title' => Str::limit((! empty($data['equipment']) ? $data['equipment'].' : ' : '').$data['description'], 120),
                'description' => $data['description']."\n\n".__('Contact préféré : :c', ['c' => $data['preferred_contact']], 'fr'),
                'equipment' => $data['equipment'] ?? null,
                'site_address' => $data['site_address'],
                'commune' => $data['commune'],
                'source' => $request->user() ? 'portal' : 'web',
                'locale' => app()->getLocale(),
            ]);
            foreach ($request->file('files', []) as $file) {
                $store->store($file, $ticket, $request->user()?->id);
            }
            $leads->logInteraction($client, 'Demande d\'intervention '.$ticket->reference, $data['description'], $ticket);

            return $ticket;
        });

        $leads->alertStaff('tickets.manage', ($ticket->priority === 'urgent' ? 'URGENT · ' : '').'Nouvelle intervention '.$ticket->reference, $ticket->client->name.' · '.$ticket->commune.' · '.$ticket->title, url('/admin/tickets/'.$ticket->id));
        if ($ticket->client->email) {
            Notification::route('mail', $ticket->client->email)->notify(new RequestReceived('intervention', $ticket->reference, app()->getLocale()));
        }
        rescue(fn () => app(MessageService::class)->notify('intervention_received', $ticket->client, ['reference' => $ticket->reference], $ticket, app()->getLocale())); // M17 : SMS de confirmation

        return redirect()->to(lroute('thanks'))->with('thanks', ['kind' => 'intervention', 'reference' => $ticket->reference]);
    }
}
