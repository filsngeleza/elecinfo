<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Langue de l'API d'après Accept-Language (fr ou en). */
class ApiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale($request->getPreferredLanguage(array_keys(config('elecinfo.locales'))) ?: 'fr');

        return $next($request);
    }
}
