<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Cible du QR code collé sur un équipement (M11). Accessible aux seuls utilisateurs autorisés (gmao.view) ;
 * une personne non connectée est envoyée vers la page de connexion, puis revient ici.
 */
class EquipmentScanController extends Controller
{
    public function __invoke(Request $request, string $token): View
    {
        abort_unless($request->user()->can('gmao.view'), 403);
        $eq = Equipment::query()->where('qr_token', $token)
            ->with(['client', 'site', 'contract', 'failures' => fn ($q) => $q->limit(5), 'parts', 'planStates.plan'])->firstOrFail();
        Audit::log('equipment.scanned', $eq, ['code' => $eq->code]);
        $open = $eq->tickets()->whereNotIn('status', ['resolved', 'closed', 'cancelled'])->latest()->get();

        return view('tech.equipment', ['eq' => $eq, 'open' => $open]);
    }
}
