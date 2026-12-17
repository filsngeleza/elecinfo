<?php

namespace App\Http\Middleware;

use App\Services\CommunicationService;
use App\Services\HrService;
use App\Services\MaintenanceService;
use App\Services\ProjectAutomation;
use App\Services\SupplierService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hébergement OVH sans processus permanent : les tâches automatiques (alertes de retard, rapports périodiques)
 * s'exécutent au plus une fois par heure, après la réponse, lors d'une visite du back-office.
 */
class RunBackOfficeAutomation
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($request->user()?->is_staff && ! app()->runningUnitTests()) {
            app(ProjectAutomation::class)->tickIfDue();
            app(MaintenanceService::class)->tickIfDue();
            app(SupplierService::class)->tickIfDue();
            app(HrService::class)->tickIfDue();
            app(CommunicationService::class)->tickIfDue();
        }
    }
}
