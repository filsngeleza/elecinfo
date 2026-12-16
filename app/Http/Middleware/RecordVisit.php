<?php

namespace App\Http\Middleware;

use App\Services\VisitStats;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/** Compte la page vue après l'envoi de la réponse : aucun ralentissement pour le visiteur, aucune erreur visible. */
class RecordVisit
{
    public function __construct(private VisitStats $stats) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            if ($this->stats->shouldRecord($request, $response)) {
                $this->stats->record($request);
            }
        } catch (\Throwable $e) {
            Log::warning('Statistiques de visite non enregistrées : '.$e->getMessage());
        }
    }
}
