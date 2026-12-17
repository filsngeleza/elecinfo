<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\ProductWarranty;
use App\Models\ShopOrder;
use App\Services\OnlinePaymentService;
use App\Services\ShopOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Espace client : commandes de la boutique, validation interne, retours et certificats de garantie (M06). */
class PortalShopController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $orders = $user->client_id
            ? ShopOrder::query()->where('client_id', $user->client_id)->latest('id')->paginate(15)
            : ShopOrder::query()->whereRaw('1 = 0')->paginate(15);

        return view('portal.orders.index', ['orders' => $orders, 'pending' => $user->can_approve_orders && $user->client_id
            ? ShopOrder::query()->where('client_id', $user->client_id)->where('status', 'pending_approval')->where('user_id', '!=', $user->id)->count() : 0]);
    }

    public function show(Request $request, ShopOrder $order, ShopOrderService $orders): View
    {
        $this->authorizeOrder($request, $order);
        $order->load(['items.product', 'events', 'zone', 'invoice', 'user', 'returns.items', 'returns.creditNote']);
        $user = $request->user();
        $warranties = ProductWarranty::query()->whereIn('shop_order_item_id', $order->items->pluck('id'))->with('product')->get();

        return view('portal.orders.show', [
            'order' => $order, 'warranties' => $warranties,
            'canApprove' => $order->status === 'pending_approval' && $user->can_approve_orders && (int) $user->id !== (int) $order->user_id,
            'returnable' => $order->status === 'delivered' ? $order->items->mapWithKeys(fn ($i) => [$i->id => $i->quantity - $orders->returnedQty($i)])->filter(fn ($q) => $q > 0) : collect(),
            'payLink' => $order->status === 'awaiting_payment' && $order->invoice && (float) $order->invoice->balance > 0 ? app(OnlinePaymentService::class)->link($order->invoice) : null,
        ]);
    }

    public function pdf(Request $request, ShopOrder $order, ShopOrderService $orders): Response
    {
        $this->authorizeOrder($request, $order);

        return response($orders->orderPdf($order), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$order->number.'.pdf"']);
    }

    public function approve(Request $request, ShopOrder $order, ShopOrderService $orders): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:190']]);
        $orders->approve($order, $request->user(), $data['decision'] === 'approve', $data['note'] ?? null);

        return back()->with('status', $data['decision'] === 'approve' ? __('Commande validée : la facture a été émise.') : __('Commande refusée.'));
    }

    public function requestReturn(Request $request, ShopOrder $order, ShopOrderService $orders): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $data = $request->validate(['quantities' => ['array'], 'quantities.*' => ['integer', 'min:0'], 'reason' => ['required', 'string', 'max:190']], [], ['reason' => __('motif')]);
        $r = $orders->requestReturn($order->load('items'), $request->user(), array_map('intval', $data['quantities'] ?? []), $data['reason']);

        return back()->with('status', __('Demande de retour :number enregistrée : nous vous recontactons pour la reprise du matériel.', ['number' => $r->number]));
    }

    public function warranty(Request $request, ProductWarranty $warranty, ShopOrderService $orders): Response
    {
        abort_unless($request->user()->client_id && (int) $warranty->client_id === (int) $request->user()->client_id, 404);

        return response($orders->warrantyPdf($warranty), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$warranty->number.'.pdf"']);
    }

    private function authorizeOrder(Request $request, ShopOrder $order): void
    {
        abort_unless($request->user()->client_id && (int) $order->client_id === (int) $request->user()->client_id, 404);
    }
}
