<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Une seule adresse pour le site (SEO) : toute requête reçue sur un autre nom d'hôte que celui d'APP_URL
 * (par exemple elecinfo.pro sans « www ») est redirigée en 301 vers l'adresse officielle, chemin et paramètres conservés.
 * Activé par APP_FORCE_CANONICAL_HOST=true (production).
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.force_canonical_host')) {
            return $next($request);
        }

        $target = parse_url((string) config('app.url'));
        $host = strtolower($target['host'] ?? '');
        $scheme = $target['scheme'] ?? 'https';

        // Seul le nom d'hôte est comparé : le passage en HTTPS est déjà assuré par OVH,
        // et le schéma vu par PHP derrière le proxy n'est pas toujours fiable (risque de boucle).
        if ($host !== '' && strtolower($request->getHost()) !== $host) {
            return redirect()->away($scheme.'://'.$host.$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
