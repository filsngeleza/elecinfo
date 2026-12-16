<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\SiteHealth;
use Illuminate\Http\JsonResponse;

/**
 * Point de contrôle public pour la surveillance de disponibilité (UptimeRobot, GitHub Actions).
 * Il ne publie que l'état de chaque contrôle, sans détail technique : les détails sont dans le back-office
 * (page « Santé du site »). Réponse 503 si la base de données ou le stockage est indisponible.
 */
class HealthController extends Controller
{
    public function __invoke(SiteHealth $health): JsonResponse
    {
        $checks = $health->checks();
        $status = $health->overall($checks);

        return response()->json([
            'status' => $status,
            'checks' => collect($checks)->map(fn ($c) => $c['status'])->all(),
            'release' => config('app.release'),
            'time' => now()->toIso8601String(),
        ], $status === 'fail' ? 503 : 200, ['Cache-Control' => 'no-store']);
    }
}
