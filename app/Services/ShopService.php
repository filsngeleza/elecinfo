<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Client;
use App\Models\DeliveryZone;
use App\Models\DiscountCode;
use App\Models\Product;
use App\Models\StockItem;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Boutique (M06) : disponibilité, panier, codes de réduction, calcul des montants.
 * - Disponibilité : stock disponible (physique − réservations) des articles reliés au produit. Hors stock, le produit est
 *   « sur commande » ou « indisponible » selon son paramétrage ; un produit indisponible ne peut pas être commandé.
 * - Panier : rattaché au compte et conservé 30 jours après sa dernière modification ; pour un visiteur, lié à la session.
 */
class ShopService
{
    public function __construct(private ShopPricing $pricing) {}

    public function availableQty(Product $p): float
    {
        return (float) StockItem::query()->where('product_id', $p->id)->where('active', true)->get()->sum(fn (StockItem $i) => max(0, $i->available()));
    }

    /** @return array{status: string, label: string, orderable: bool, qty: float} */
    public function availability(Product $p): array
    {
        $qty = $this->availableQty($p);
        if ($qty > 0) {
            return ['status' => 'in_stock', 'label' => __('En stock'), 'orderable' => (bool) $p->orderable, 'qty' => $qty];
        }

        return $p->out_of_stock_mode === 'unavailable'
            ? ['status' => 'unavailable', 'label' => __('Indisponible'), 'orderable' => false, 'qty' => 0.0]
            : ['status' => 'on_order', 'label' => __('Sur commande'), 'orderable' => (bool) $p->orderable, 'qty' => 0.0];
    }

    // ---- Panier ----

    public function cartFor(?User $user, ?string $token, bool $create = false): ?Cart
    {
        if ($user) {
            $cart = Cart::query()->where('user_id', $user->id)->first();
            if ($cart && $cart->updated_at->lt(now()->subDays(Cart::KEEP_DAYS))) {
                $cart->items()->delete(); // conservé 30 jours après la dernière modification
                $cart->update(['discount_code' => null]);
            }

            return $cart ?? ($create ? Cart::query()->create(['user_id' => $user->id]) : null);
        }
        if (! $token) {
            return null;
        }

        return Cart::query()->where('token', $token)->whereNull('user_id')->first() ?? ($create ? Cart::query()->create(['token' => $token]) : null);
    }

    /** À la connexion, le panier du visiteur rejoint celui du compte. */
    public function mergeGuestCart(User $user, ?string $token): void
    {
        $guest = $token ? Cart::query()->where('token', $token)->whereNull('user_id')->with('items')->first() : null;
        if (! $guest || $guest->items->isEmpty()) {
            return;
        }
        $cart = $this->cartFor($user, null, true);
        foreach ($guest->items as $item) {
            $line = $cart->items()->firstOrNew(['product_id' => $item->product_id]);
            $line->quantity = min(999, (int) $line->quantity + $item->quantity);
            $line->save();
        }
        if (! $cart->discount_code && $guest->discount_code) {
            $cart->discount_code = $guest->discount_code;
        }
        $cart->touch();
        $guest->delete();
    }

    public function add(Cart $cart, Product $p, int $qty): void
    {
        if (! $p->isPublished() || ! $this->availability($p)['orderable']) {
            throw ValidationException::withMessages(['product' => __('Ce produit ne peut pas être commandé en ligne : demandez un prix.')]);
        }
        $line = $cart->items()->firstOrNew(['product_id' => $p->id]);
        $line->quantity = max(1, min(999, (int) $line->quantity + $qty));
        $line->save();
        $cart->touch();
    }

    public function setQuantity(Cart $cart, int $productId, int $qty): void
    {
        if ($qty <= 0) {
            $cart->items()->where('product_id', $productId)->delete();
        } else {
            $cart->items()->where('product_id', $productId)->update(['quantity' => min(999, $qty)]);
        }
        $cart->touch();
    }

    // ---- Codes de réduction ----

    public function checkCode(string $code, float $subtotal): DiscountCode
    {
        $c = DiscountCode::query()->where('code', mb_strtoupper(trim($code)))->first();
        $now = now();
        $msg = match (true) {
            ! $c || ! $c->active => __('Ce code de réduction n\'existe pas.'),
            $c->starts_at && $c->starts_at->gt($now) => __('Ce code de réduction n\'est valable qu\'à partir du :date.', ['date' => $c->starts_at->timezone(config('elecinfo.timezone'))->format('d/m/Y')]),
            $c->ends_at && $c->ends_at->lte($now) => __('Ce code de réduction a expiré le :date.', ['date' => $c->ends_at->timezone(config('elecinfo.timezone'))->format('d/m/Y')]),
            $c->max_uses !== null && $c->uses >= $c->max_uses => __('Ce code de réduction a déjà été utilisé le nombre maximal de fois.'),
            $c->min_order !== null && $subtotal < (float) $c->min_order => __('Ce code de réduction demande un minimum d\'achat de :amount.', ['amount' => money((float) $c->min_order, 'USD')]),
            default => null,
        };
        if ($msg) {
            throw ValidationException::withMessages(['code' => $msg]);
        }

        return $c;
    }

    public function discountAmount(DiscountCode $c, float $subtotal): float
    {
        $amount = $c->type === 'percent' ? $subtotal * (float) $c->value / 100 : (float) $c->value;
        if ($c->max_discount !== null) {
            $amount = min($amount, (float) $c->max_discount); // plafond
        }

        return round(min($amount, $subtotal), 2);
    }

    /**
     * Montants du panier pour un client donné.
     *
     * @return array{lines: list<array{product: Product, quantity: int, unit_price: float, base: float, promo: bool, negotiated: bool, line_total: float, availability: array}>, subtotal: float, discount: float, code: ?DiscountCode, code_error: ?string, delivery_fee: float, tax_rate: float, tax: float, total: float}
     */
    public function totals(Cart $cart, ?Client $client, ?DeliveryZone $zone = null, ?string $code = null): array
    {
        $lines = [];
        $subtotal = 0.0;
        foreach ($cart->items()->with('product.image')->get() as $item) {
            $p = $item->product;
            if (! $p) {
                continue;
            }
            $price = $this->pricing->priceFor($p, $client);
            $total = round($price['price'] * $item->quantity, 2);
            $lines[] = ['product' => $p, 'quantity' => $item->quantity, 'unit_price' => $price['price'], 'base' => $price['base'], 'promo' => $price['promo'],
                'negotiated' => $price['negotiated'], 'line_total' => $total, 'availability' => $this->availability($p)];
            $subtotal += $total;
        }
        $subtotal = round($subtotal, 2);
        $discount = 0.0;
        $dc = null;
        $codeError = null;
        $code ??= $cart->discount_code;
        if ($code) {
            try {
                $dc = $this->checkCode($code, $subtotal);
                $discount = $this->discountAmount($dc, $subtotal);
            } catch (ValidationException $e) {
                $codeError = collect($e->errors())->flatten()->first();
            }
        }
        $fee = $zone ? round((float) $zone->fee, 2) : 0.0;
        $rate = (float) settings('vat_rate', 0);
        $tax = round(($subtotal - $discount + $fee) * $rate / 100, 2);

        return ['lines' => $lines, 'subtotal' => $subtotal, 'discount' => $discount, 'code' => $dc, 'code_error' => $codeError, 'delivery_fee' => $fee,
            'tax_rate' => $rate, 'tax' => $tax, 'total' => round($subtotal - $discount + $fee + $tax, 2)];
    }

    public static function newToken(): string
    {
        return Str::random(40);
    }
}
