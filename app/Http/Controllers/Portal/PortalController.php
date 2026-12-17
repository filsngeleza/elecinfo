<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Quote;
use App\Models\QuoteRequest;
use App\Models\Ticket;
use App\Services\Audit;
use App\Services\LeadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Espace client (M12, socle MVP) : tableau de bord, demandes, devis, interventions, profil.
 * Chaque requête est filtrée sur la fiche client de l'utilisateur connecté.
 */
class PortalController extends Controller
{
    public function dashboard(Request $request): View
    {
        $client = $request->user()->client;
        $empty = collect();

        return view('portal.dashboard', [
            'client' => $client,
            'requests' => $client ? $client->quoteRequests()->latest()->limit(10)->get() : $empty,
            'quotes' => $client ? $client->quotes()->whereIn('status', ['sent', 'accepted', 'refused', 'expired', 'converted'])->latest('sent_at')->limit(10)->get() : $empty,
            'tickets' => $client ? $client->tickets()->latest()->limit(10)->get() : $empty,
            'documents' => $client ? Document::query()->where('client_id', $client->id)->where('visible_to_client', true)
                ->where('current_version', '>', 0)->latest('updated_at')->limit(20)->get() : $empty,
        ]);
    }

    public function quoteRequest(Request $request, QuoteRequest $quoteRequest): View
    {
        $this->authorizeClient($request, $quoteRequest->client_id);
        $quoteRequest->load('attachments');

        return view('portal.request', ['qr' => $quoteRequest]);
    }

    public function quote(Request $request, Quote $quote): View
    {
        $this->authorizeClient($request, $quote->client_id);
        abort_unless(in_array($quote->status, ['sent', 'accepted', 'refused', 'expired', 'converted'], true), 404);
        $quote->load('items');

        return view('portal.quote', ['q' => $quote]);
    }

    public function ticket(Request $request, Ticket $ticket): View
    {
        $this->authorizeClient($request, $ticket->client_id);
        $ticket->load(['events' => fn ($q) => $q->where('visible_to_client', true), 'attachments', 'technicians']);

        return view('portal.ticket', ['t' => $ticket]);
    }

    /** Évaluation de l'intervention par le client (une fois, intervention terminée). */
    public function rate(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorizeClient($request, $ticket->client_id);
        abort_unless($ticket->canBeRated(), 403);
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        $ticket->forceFill(['satisfaction_rating' => $data['rating'], 'satisfaction_comment' => $data['comment'] ?? null, 'rated_at' => now()])->save();
        Audit::log('ticket.rated', $ticket, ['rating' => (int) $data['rating']]);

        return back()->with('status', __('Merci pour votre évaluation.'));
    }

    public function profile(Request $request): View
    {
        return view('portal.profile', ['user' => $request->user()]);
    }

    public function updateProfile(Request $request, LeadService $leads): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^[+0-9\s().-]{8,20}$/'],
            'locale' => ['required', 'in:'.implode(',', array_keys(config('elecinfo.locales')))],
        ]);
        $request->user()->update(['name' => $data['name'], 'phone' => $leads->normalizePhone($data['phone']), 'locale' => $data['locale']]);
        if ($client = $request->user()->client) {
            $wa = $request->boolean('whatsapp_opt_in');
            $mk = $request->boolean('marketing_consent');
            $client->update([
                'locale' => $data['locale'],
                'whatsapp_opt_in_at' => $wa ? ($client->whatsapp_opt_in_at ?? now()) : null,
                'whatsapp_opt_in_source' => $wa ? ($client->whatsapp_opt_in_source ?? 'espace client') : null,
                'marketing_consent' => $mk,
                'marketing_consent_at' => $mk ? ($client->marketing_consent_at ?? now()) : $client->marketing_consent_at,
            ]);
            if ($client->wasChanged(['whatsapp_opt_in_at', 'marketing_consent'])) {
                Audit::log('client.consents', $client, ['whatsapp' => $wa, 'marketing' => $mk], $request->user()->id);
            }
        }

        return back()->with('status', __('Vos informations sont enregistrées.'));
    }

    private function authorizeClient(Request $request, ?int $clientId): void
    {
        abort_unless($clientId && $request->user()->client_id === $clientId, 404);
    }
}
