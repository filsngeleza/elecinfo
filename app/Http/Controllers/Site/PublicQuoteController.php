<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\QuotePdf;
use App\Services\QuoteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Consultation, acceptation ou refus d'un devis par lien sécurisé (M03).
 * Le jeton n'est stocké qu'en empreinte SHA-256 ; un devis remplacé par une nouvelle version n'est plus accessible.
 */
class PublicQuoteController extends Controller
{
    public function __construct(private QuoteService $quotes) {}

    public function show(string $token): View
    {
        $quote = $this->quotes->findByToken($token) ?? abort(404);
        $quote->load(['items', 'client']);

        return view('site.quote-public', ['q' => $quote, 'token' => $token, 'noindex' => true]);
    }

    public function pdf(string $token, QuotePdf $pdf): Response
    {
        $quote = $this->quotes->findByToken($token) ?? abort(404);

        return response($pdf->render($quote), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->filename($quote).'"',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function respond(Request $request, string $token): RedirectResponse
    {
        $quote = $this->quotes->findByToken($token) ?? abort(404);
        $data = $request->validate([
            'decision' => ['required', 'in:accept,refuse'],
            'name' => ['required', 'string', 'max:120'],
            'reason' => ['nullable', 'required_if:decision,refuse', 'string', 'max:2000'],
            'confirm' => ['required_if:decision,accept', 'nullable', 'accepted'],
        ], [], ['name' => __('nom du signataire'), 'reason' => __('motif'), 'confirm' => __('confirmation')]);

        $this->quotes->respond($quote, $data['decision'] === 'accept', $data['name'], $data['reason'] ?? null, $request->ip());

        return back()->with('status', $data['decision'] === 'accept'
            ? __('Merci ! Votre acceptation est enregistrée. Nous vous contactons pour planifier les travaux.')
            : __('Votre réponse est enregistrée. Merci de nous avoir indiqué le motif.'));
    }
}
