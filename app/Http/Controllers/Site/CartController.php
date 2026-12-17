<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\DeliveryZone;
use App\Models\Product;
use App\Payments\GatewayManager;
use App\Services\OnlinePaymentService;
use App\Services\ShopOrderService;
use App\Services\ShopService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Panier et tunnel de commande (M06). */
class CartController extends Controller
{
    public function __construct(private ShopService $shop) {}

    private function cart(Request $request, bool $create = false): ?Cart
    {
        $user = $request->user();
        if ($user?->is_staff) {
            abort(403, __('Le personnel commande depuis le back-office.'));
        }
        $token = $request->session()->get('cart_token');
        if (! $user && ! $token && $create) {
            $token = ShopService::newToken();
            $request->session()->put('cart_token', $token);
        }

        return $this->shop->cartFor($user, $token, $create);
    }

    public function show(Request $request): View
    {
        $cart = $this->cart($request);
        $totals = $cart ? $this->shop->totals($cart, $request->user()?->client) : null;

        return view('site.shop.cart', ['cart' => $cart, 't' => $totals]);
    }

    public function add(Request $request): RedirectResponse
    {
        $data = $request->validate(['product' => ['required', 'integer'], 'quantity' => ['nullable', 'integer', 'between:1,999']]);
        $product = Product::query()->published()->findOrFail($data['product']);
        $this->shop->add($this->cart($request, true), $product, (int) ($data['quantity'] ?? 1));

        return redirect(lroute('cart.show'))->with('status', __('« :product » a été ajouté au panier.', ['product' => $product->tr('name')]));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['quantities' => ['array'], 'quantities.*' => ['integer', 'between:0,999']]);
        $cart = $this->cart($request);
        if ($cart) {
            foreach ($data['quantities'] ?? [] as $productId => $qty) {
                $this->shop->setQuantity($cart, (int) $productId, (int) $qty);
            }
        }

        return redirect(lroute('cart.show'))->with('status', __('Panier mis à jour.'));
    }

    public function code(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['nullable', 'string', 'max:40']]);
        $cart = $this->cart($request);
        if (! $cart) {
            return redirect(lroute('cart.show'));
        }
        if (blank($data['code'] ?? null)) {
            $cart->update(['discount_code' => null]);

            return redirect(lroute('cart.show'));
        }
        $t = $this->shop->totals($cart, $request->user()?->client);
        $this->shop->checkCode($data['code'], $t['subtotal']); // message clair si le code est expiré, épuisé ou inconnu
        $cart->update(['discount_code' => mb_strtoupper(trim($data['code']))]);

        return redirect(lroute('cart.show'))->with('status', __('Code de réduction appliqué.'));
    }

    public function checkout(Request $request): View|RedirectResponse
    {
        $cart = $this->cart($request);
        if (! $cart || ! $cart->items()->exists()) {
            return redirect(lroute('cart.show'));
        }
        $zones = DeliveryZone::query()->where('active', true)->orderBy('position')->get();
        $zone = $zones->firstWhere('id', (int) $request->query('zone'));

        return view('site.shop.checkout', [
            't' => $this->shop->totals($cart, $request->user()->client, $zone), 'zones' => $zones, 'zone' => $zone, 'user' => $request->user(),
            'online' => app(GatewayManager::class)->enabled(),
            'approval' => (bool) $request->user()->client?->requires_order_approval && ! $request->user()->can_approve_orders,
        ]);
    }

    public function place(Request $request, ShopOrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'fulfilment' => ['required', 'in:delivery,pickup'],
            'delivery_zone_id' => ['nullable', 'required_if:fulfilment,delivery', 'integer'],
            'delivery_address' => ['nullable', 'required_if:fulfilment,delivery', 'string', 'max:190'],
            'delivery_commune' => ['nullable', 'string', 'max:80'],
            'contact_phone' => ['required', 'string', 'regex:/^[+0-9\s().-]{8,20}$/'],
            'payment_method' => ['required', 'in:online,offline'],
            'notes' => ['nullable', 'string', 'max:190'],
            'terms' => ['accepted'],
        ], [], ['delivery_zone_id' => __('zone de livraison'), 'delivery_address' => __('adresse de livraison'), 'contact_phone' => __('téléphone'), 'terms' => __('conditions générales de vente')]);
        $cart = $this->cart($request);
        abort_unless($cart, 404);
        $order = $orders->checkout($cart, $request->user(), [...$data, 'code' => $cart->discount_code], app()->getLocale());

        if ($order->status === 'awaiting_payment' && $order->payment_method === 'online' && $order->invoice) {
            return redirect(app(OnlinePaymentService::class)->link($order->invoice));
        }

        return redirect(lroute('portal.orders.show', $order))->with('status', $order->status === 'pending_approval'
            ? __('Commande enregistrée : elle attend la validation d\'un responsable de votre entreprise.')
            : __('Commande enregistrée. Réglez la facture pour que nous préparions votre commande.'));
    }
}
