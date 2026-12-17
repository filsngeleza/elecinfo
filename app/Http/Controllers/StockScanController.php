<?php

namespace App\Http\Controllers;

use App\Filament\Resources\StockItemResource;
use App\Models\StockItem;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Cible du QR code d'un article (M07) : ouvre la fiche de l'article, pour les seuls utilisateurs autorisés (stock.view). */
class StockScanController extends Controller
{
    public function __invoke(Request $request, string $token): RedirectResponse
    {
        abort_unless($request->user()->can('stock.view'), 403);
        $item = StockItem::query()->where('qr_token', $token)->firstOrFail();
        Audit::log('stock.scanned', $item, ['sku' => $item->sku]);

        return redirect(StockItemResource::getUrl('view', ['record' => $item], panel: 'admin'));
    }
}
