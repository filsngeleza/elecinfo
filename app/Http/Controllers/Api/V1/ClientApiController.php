<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Models\QuoteRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Audit;
use App\Services\LeadService;
use App\Services\TicketService;
use App\Support\QuoteForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * API client v1 (application mobile) : jeton Sanctum personnel, accès limité à la fiche client du compte.
 * Le personnel n'utilise pas l'API pour l'instant (back-office web avec double authentification).
 */
class ClientApiController extends Controller
{
    public function token(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string'], 'device_name' => ['required', 'string', 'max:80']]);
        $user = User::query()->where('email', mb_strtolower($data['email']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->is_active || $user->is_staff) {
            Audit::log('api.login_failed', null, ['email' => $data['email']]);
            throw ValidationException::withMessages(['email' => __('Identifiants incorrects.')]);
        }
        if (! $user->hasVerifiedEmail() || ! $user->client_id) {
            throw ValidationException::withMessages(['email' => __('Vérifiez d\'abord votre adresse e-mail depuis le lien reçu.')]);
        }

        $token = $user->createToken($data['device_name'], ['client'])->plainTextToken;
        Audit::log('api.token_created', $user, ['device' => $data['device_name']], $user->id);

        return response()->json(['token' => $token, 'token_type' => 'Bearer'], 201);
    }

    public function revoke(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }

    public function me(Request $request): JsonResponse
    {
        $u = $request->user()->load('client');

        return response()->json(['data' => ['name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'locale' => $u->locale, 'client' => $u->client?->only(['name', 'type', 'commune'])]]);
    }

    public function quoteRequests(Request $request): JsonResponse
    {
        return response()->json(['data' => QuoteRequest::query()->where('client_id', $this->clientId($request))->latest()->get()
            ->map(fn ($q) => ['reference' => $q->reference, 'domain' => $q->domain, 'status' => $q->status, 'created_at' => $q->created_at->toIso8601String()])]);
    }

    public function quotes(Request $request): JsonResponse
    {
        return response()->json(['data' => Quote::query()->where('client_id', $this->clientId($request))
            ->whereIn('status', ['sent', 'accepted', 'refused', 'expired', 'converted'])->latest()->get()
            ->map(fn ($q) => ['number' => $q->displayNumber(), 'title' => $q->title, 'status' => $q->status, 'total' => (float) $q->total, 'currency' => $q->currency, 'valid_until' => $q->valid_until?->toDateString()])]);
    }

    public function tickets(Request $request): JsonResponse
    {
        return response()->json(['data' => Ticket::query()->where('client_id', $this->clientId($request))->latest()->get()
            ->map(fn (Ticket $t) => ['reference' => $t->reference, 'title' => $t->title, 'status' => $t->status, 'priority' => $t->priority, 'scheduled_at' => $t->scheduled_at?->toIso8601String()])]);
    }

    public function ticket(Request $request, string $reference): JsonResponse
    {
        $t = Ticket::query()->where('client_id', $this->clientId($request))->where('reference', $reference)->firstOrFail();
        $t->load(['events' => fn ($q) => $q->where('visible_to_client', true)]);

        return response()->json(['data' => [
            'reference' => $t->reference, 'title' => $t->title, 'description' => $t->description, 'status' => $t->status, 'priority' => $t->priority,
            'scheduled_at' => $t->scheduled_at?->toIso8601String(), 'resolution' => $t->resolution,
            'history' => $t->events->map(fn ($e) => ['at' => $e->created_at->toIso8601String(), 'status' => $e->to_status, 'note' => $e->note])->values(),
        ]]);
    }

    public function createTicket(Request $request, TicketService $tickets, LeadService $leads): JsonResponse
    {
        $data = $request->validate([
            'domain' => ['required', Rule::in(array_keys(config('elecinfo.domains')))],
            'type' => ['required', Rule::in(['depannage', 'corrective', 'preventive', 'installation'])],
            'priority' => ['required', Rule::in(['urgent', 'high', 'normal', 'low'])],
            'equipment' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'site_address' => ['required', 'string', 'max:255'],
            'commune' => ['required', Rule::in([...QuoteForm::COMMUNES, 'Autre'])],
        ]);
        $user = $request->user();
        $t = $tickets->create([...$data, 'client_id' => $this->clientId($request), 'user_id' => $user->id, 'title' => \Illuminate\Support\Str::limit($data['description'], 120), 'source' => 'mobile', 'locale' => $user->locale ?: 'fr'], $user);
        $leads->logInteraction($t->client, 'Demande d\'intervention '.$t->reference.' (application)', $data['description'], $t);
        $leads->alertStaff('tickets.manage', ($t->priority === 'urgent' ? 'URGENT · ' : '').'Nouvelle intervention '.$t->reference, $t->client->name.' · '.$t->title, url('/admin/tickets/'.$t->id));

        return response()->json(['data' => ['reference' => $t->reference, 'status' => $t->status, 'due_at' => $t->due_at->toIso8601String()]], 201);
    }

    private function clientId(Request $request): int
    {
        $u = $request->user();
        abort_unless($u->client_id && ! $u->is_staff && $u->is_active && $u->tokenCan('client'), 403);

        return $u->client_id;
    }
}
