<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** L'espace client est réservé aux comptes clients actifs ; le personnel utilise le back-office. */
class EnsureClientAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->is_active) {
            abort(403);
        }
        if ($user->is_staff) {
            return redirect('/admin');
        }

        return $next($request);
    }
}
