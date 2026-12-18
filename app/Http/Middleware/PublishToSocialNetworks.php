<?php

namespace App\Http\Middleware;

use App\Services\SocialPublisher;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Diffusion sur les réseaux sociaux après la réponse (aucun ralentissement visible) : juste après l'enregistrement
 * d'un contenu publié, et au plus toutes les 5 minutes pour les publications programmées. Pas de cron nécessaire.
 */
class PublishToSocialNetworks
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! app()->runningUnitTests()) {
            app(SocialPublisher::class)->tickIfDue();
        }
    }
}
