<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\DeliveryZone;
use App\Models\DiscountCode;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductWarranty;
use App\Models\ReturnRequest;
use App\Models\ReturnRequestItem;
use App\Models\Sequence;
use App\Models\ShopOrder;
use App\Models\ShopOrderItem;
use App\Models\StockItem;
use App\Models\StockLocation;
use App\Models\StockReservation;
use App\Models\User;
use App\Notifications\ShopOrderNotification;
use App\Payments\GatewayManager;
use App\Support\BrandedPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Commandes de la boutique (M06).
 * Tunnel : panier → commande (livraison ou retrait) → validation interne si le compte entreprise l'exige →
 * facture émise → paiement (en ligne si activé, sinon mobile money, virement ou espèces enregistrés par la comptabilité).
 * Une commande payée crée les réservations de stock et son bon de commande client (PDF CMD-AAAA-NNNN).
 * À la livraison : sortie de stock, garanties et certificats. Un retour accepté génère un avoir lié à la facture d'origine.
 */
class ShopOrderService
{
    public function __construct(private ShopService $shop, private InvoiceService $invoices, private StockService $stock, private LeadService $leads) {}

    public function checkout(Cart $cart, User $buyer, array $data, string $locale = 'fr'): ShopOrder
    {
        $client = $buyer->client ?? $this->leads->findOrCreateClient(['name' => $buyer->name, 'email' => $buyer->email, 'phone' => $buyer->phone], 'web', $buyer, false);
        if (! $buyer->client_id) {
            $buyer->update(['client_id' => $client->id]);
        }
        $fulfilment = $data['fulfilment'] ?? null;
        if (! in_array($fulfilment, ['delivery', 'pickup'], true)) {
            throw ValidationException::withMessages(['fulfilment' => __('Choisissez la livraison ou le retrait.')]);
        }
        $zone = null;
        if ($fulfilment === 'delivery') {
            $zone = DeliveryZone::query()->where('active', true)->find($data['delivery_zone_id'] ?? null);
            if (! $zone || blank($data['delivery_address'] ?? null)) {
                throw ValidationException::withMessages(['delivery_zone_id' => __('Choisissez la zone et indiquez l\'adresse de livraison.')]);
            }
        }
        $method = $data['payment_method'] ?? 'offline';
        if ($method === 'online' && ! app(GatewayManager::class)->enabled()) {
            $method = 'offline';
        }

        return DB::transaction(function () use ($cart, $buyer, $client, $data, $fulfilment, $zone, $method, $locale) {
            $t = $this->shop->totals($cart, $client, $zone, filled($data['code'] ?? null) ? $data['code'] : null);
            if (! $t['lines']) {
                throw ValidationException::withMessages(['cart' => __('Votre panier est vide.')]);
            }
            if ($t['code_error']) {
                throw ValidationException::withMessages(['code' => $t['code_error']]);
            }
            foreach ($t['lines'] as $l) {
                if (! $l['availability']['orderable']) {
                    throw ValidationException::withMessages(['cart' => __('« :product » n\'est plus disponible à la commande.', ['product' => $l['product']->tr('name')])]);
                }
            }
            if ($t['code']) {
                $code = DiscountCode::query()->lockForUpdate()->find($t['code']->id);
                if ($code->max_uses !== null && $code->uses >= $code->max_uses) {
                    throw ValidationException::withMessages(['code' => __('Ce code de réduction a déjà été utilisé le nombre maximal de fois.')]);
                }
                $code->increment('uses');
            }
            $needsApproval = $client->requires_order_approval && ! $buyer->can_approve_orders;
            $order = ShopOrder::query()->create([
                'number' => Sequence::next('shop_order', 'CMD'), 'client_id' => $client->id, 'user_id' => $buyer->id,
                'status' => $needsApproval ? 'pending_approval' : 'awaiting_payment', 'fulfilment' => $fulfilment,
                'delivery_zone_id' => $zone?->id, 'delivery_address' => $fulfilment === 'delivery' ? mb_substr((string) $data['delivery_address'], 0, 190) : null,
                'delivery_commune' => $fulfilment === 'delivery' ? mb_substr((string) ($data['delivery_commune'] ?? ''), 0, 80) ?: null : null,
                'contact_phone' => $this->leads->normalizePhone($data['contact_phone'] ?? $buyer->phone) ?? (string) $buyer->phone,
                'payment_method' => $method, 'currency' => 'USD', 'subtotal' => $t['subtotal'], 'discount' => $t['discount'], 'delivery_fee' => $t['delivery_fee'],
                'tax' => $t['tax'], 'total' => $t['total'], 'discount_code_id' => $t['code']?->id, 'notes' => mb_substr((string) ($data['notes'] ?? ''), 0, 190) ?: null, 'locale' => $locale,
            ]);
            foreach ($t['lines'] as $l) {
                $p = $l['product'];
                $order->items()->create([
                    'product_id' => $p->id, 'stock_item_id' => StockItem::query()->where('product_id', $p->id)->where('active', true)->value('id'),
                    'description' => $p->tr('name', 'fr').($p->sku ? ' ('.$p->sku.')' : ''), 'quantity' => $l['quantity'], 'unit_price' => $l['unit_price'],
                    'line_total' => $l['line_total'], 'warranty_months' => $p->warranty_months ?: ($p->feature('warranty_months') ? (int) $p->feature('warranty_months') : null),
                ]);
            }
            $this->event($order, $order->status, null, $buyer->id);
            $cart->items()->delete();
            $cart->update(['discount_code' => null]);
            Audit::log('shop.order', $order, ['number' => $order->number, 'total' => (float) $order->total], $buyer->id);

            if ($needsApproval) {
                foreach ($client->users()->where('can_approve_orders', true)->where('is_active', true)->get() as $approver) {
                    $this->safely(fn () => $approver->notify(new ShopOrderNotification($order, 'approval')));
                }
            } else {
                $this->confirm($order);
            }

            return $order->refresh();
        });
    }

    /** Validation interne d'un compte entreprise : par un acheteur habilité du même client, autre que l'auteur. */
    public function approve(ShopOrder $order, User $approver, bool $accept = true, ?string $note = null): void
    {
        if ($order->status !== 'pending_approval') {
            throw ValidationException::withMessages(['status' => __('Cette commande n\'attend pas de validation.')]);
        }
        if ((int) $approver->client_id !== (int) $order->client_id || ! $approver->can_approve_orders || (int) $approver->id === (int) $order->user_id) {
            throw ValidationException::withMessages(['status' => __('Seul un responsable habilité de votre entreprise, autre que l\'acheteur, peut valider cette commande.')]);
        }
        DB::transaction(function () use ($order, $approver, $accept, $note) {
            $order->update(['approved_by' => $approver->id, 'approved_at' => now()]);
            if (! $accept) {
                $this->cancel($order, $approver, $note ?: __('Refusée par le responsable de l\'entreprise.'));

                return;
            }
            $order->update(['status' => 'awaiting_payment']);
            $this->event($order, 'awaiting_payment', __('Validée par :name', ['name' => $approver->name]), $approver->id);
            $this->confirm($order);
        });
    }

    /** Facture émise automatiquement ; le client reçoit la confirmation et les modalités de paiement. */
    public function confirm(ShopOrder $order): void
    {
        $order->loadMissing(['items', 'discountCode']);
        $invoice = Invoice::query()->create([
            'type' => 'final', 'status' => 'draft', 'client_id' => $order->client_id, 'title' => 'Commande boutique '.$order->number,
            'domain' => 'commerce', 'currency' => 'USD', 'tax_rate' => (float) settings('vat_rate', 0),
        ]);
        $pos = 0;
        foreach ($order->items as $i) {
            $invoice->items()->create(['description' => $i->description, 'quantity' => $i->quantity, 'unit' => 'u', 'unit_price' => $i->unit_price, 'position' => ++$pos]);
        }
        if ((float) $order->delivery_fee > 0) {
            $invoice->items()->create(['description' => 'Livraison ('.$order->zone?->name.')', 'quantity' => 1, 'unit' => 'forfait', 'unit_price' => $order->delivery_fee, 'position' => ++$pos]);
        }
        if ((float) $order->discount > 0) {
            $invoice->items()->create(['description' => 'Réduction (code '.$order->discountCode?->code.')', 'quantity' => 1, 'unit' => 'forfait', 'unit_price' => -1 * (float) $order->discount, 'position' => ++$pos]);
        }
        $this->invoices->issue($invoice, null);
        $order->update(['invoice_id' => $invoice->id]);
        $this->notifyBuyer($order, 'confirmed');
    }

    /** Facture de la commande soldée (paiement en ligne ou encaissement rapproché) : commande payée, stock réservé. */
    public function onInvoicePaid(Invoice $invoice): void
    {
        $order = ShopOrder::query()->where('invoice_id', $invoice->id)->where('status', 'awaiting_payment')->first();
        if (! $order) {
            return;
        }
        DB::transaction(function () use ($order) {
            $order->update(['status' => 'paid', 'paid_at' => now()]);
            $this->event($order, 'paid', null, null);
            foreach ($order->items()->with('stockItem')->get() as $i) {
                if (! $i->stockItem) {
                    continue;
                }
                $qty = min((float) $i->quantity, max(0, $i->stockItem->available()));
                if ($qty > 0) {
                    $this->stock->reserve($i->stockItem, $qty, $order, null, 'Commande '.$order->number);
                }
            }
            Audit::log('shop.order_paid', $order, ['number' => $order->number]);
        });
        $this->notifyBuyer($order, 'paid');
    }

    public function transition(ShopOrder $order, string $to, User $by, ?string $note = null, array $serials = []): void
    {
        if (! in_array($to, ShopOrder::TRANSITIONS[$order->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => 'Passage impossible de « '.(ShopOrder::STATUSES[$order->status] ?? $order->status).' » à « '.(ShopOrder::STATUSES[$to] ?? $to).' ».']);
        }
        if ($to === 'shipped' && $order->fulfilment !== 'delivery') {
            throw ValidationException::withMessages(['status' => 'Commande à retirer : utilisez « Prête au retrait ».']);
        }
        if ($to === 'ready' && $order->fulfilment !== 'pickup') {
            throw ValidationException::withMessages(['status' => 'Commande à livrer : utilisez « En cours de livraison ».']);
        }
        if ($to === 'cancelled') {
            $this->cancel($order, $by, $note);

            return;
        }
        DB::transaction(function () use ($order, $to, $by, $note, $serials) {
            if ($to === 'delivered') {
                $this->deliver($order, $by, $serials);
            }
            $order->update(['status' => $to]);
            $this->event($order, $to, $note, $by->id);
            Audit::log('shop.order_status', $order, ['to' => $to], $by->id);
        });
        $this->notifyBuyer($order, $to);
    }

    public function cancel(ShopOrder $order, User $by, ?string $note = null): void
    {
        if (! in_array($order->status, ['pending_approval', 'awaiting_payment'], true)) {
            throw ValidationException::withMessages(['status' => 'Une commande payée ne s\'annule pas : passez par un retour et un avoir.']);
        }
        DB::transaction(function () use ($order, $by, $note) {
            if ($order->invoice && (float) $order->invoice->balance > 0) {
                $this->invoices->creditNote($order->invoice, (float) $order->invoice->balance, 'Annulation de la commande '.$order->number, $by);
            }
            StockReservation::query()->where('reservable_type', $order->getMorphClass())->where('reservable_id', $order->id)->where('status', 'active')->update(['status' => 'released']);
            if ($order->discount_code_id) {
                DiscountCode::query()->whereKey($order->discount_code_id)->where('uses', '>', 0)->decrement('uses');
            }
            $order->update(['status' => 'cancelled']);
            $this->event($order, 'cancelled', $note, $by->id);
            Audit::log('shop.order_cancelled', $order, ['note' => $note], $by->id);
        });
        $this->notifyBuyer($order, 'cancelled');
    }

    /** Livraison : sortie de stock (consomme la réservation) et garanties par article ou par numéro de série. */
    private function deliver(ShopOrder $order, User $by, array $serials): void
    {
        $location = StockLocation::default();
        $today = today(config('elecinfo.timezone'));
        foreach ($order->items()->with('stockItem')->get() as $i) {
            $sn = array_values(array_filter(array_map('trim', (array) ($serials[$i->id] ?? $i->serials ?? []))));
            if ($i->stockItem) {
                $from = $location && $i->stockItem->physical($location->id) >= $i->quantity ? $location
                    : StockLocation::query()->whereIn('id', $i->stockItem->levels()->where('quantity', '>=', $i->quantity)->pluck('stock_location_id'))->first();
                if (! $from) {
                    throw ValidationException::withMessages(['stock' => 'Stock insuffisant pour livrer « '.$i->description.' » : réceptionnez la marchandise avant de livrer.']);
                }
                $this->stock->issue($i->stockItem, $from, (float) $i->quantity, 'sale', $order, $by, $sn, 'Commande '.$order->number);
            }
            $i->update(['serials' => $sn ?: null]);
            if ($i->warranty_months) {
                foreach ($sn ?: array_fill(0, 1, null) as $serial) {
                    ProductWarranty::query()->create([
                        'number' => Sequence::next('warranty', 'GAR'), 'shop_order_item_id' => $i->id, 'client_id' => $order->client_id,
                        'product_id' => $i->product_id, 'serial' => $serial, 'starts_on' => $today, 'ends_on' => $today->copy()->addMonths($i->warranty_months),
                    ]);
                }
            }
        }
        $order->update(['delivered_at' => now()]);
    }

    // ---- Avis vérifiés ----

    public function canReview(User $user, Product $p): ?ShopOrder
    {
        if (! $user->client_id || ProductReview::query()->where('product_id', $p->id)->where('user_id', $user->id)->exists()) {
            return null;
        }

        return ShopOrder::query()->where('client_id', $user->client_id)->where('status', 'delivered')
            ->whereHas('items', fn ($q) => $q->where('product_id', $p->id))->latest('delivered_at')->first();
    }

    public function review(User $user, Product $p, array $data): ProductReview
    {
        $order = $this->canReview($user, $p);
        if (! $order) {
            throw ValidationException::withMessages(['review' => __('Seuls les clients ayant reçu ce produit peuvent laisser un avis, une seule fois.')]);
        }
        $rating = (int) ($data['rating'] ?? 0);
        if ($rating < 1 || $rating > 5 || blank($data['body'] ?? null)) {
            throw ValidationException::withMessages(['rating' => __('Donnez une note de 1 à 5 et un commentaire.')]);
        }

        return ProductReview::query()->create([
            'product_id' => $p->id, 'user_id' => $user->id, 'shop_order_id' => $order->id, 'rating' => $rating,
            'title' => mb_substr((string) ($data['title'] ?? ''), 0, 120) ?: null, 'body' => mb_substr((string) $data['body'], 0, 2000),
        ]);
    }

    public function moderate(ProductReview $r, bool $approve, User $by, ?string $note = null): void
    {
        if (! $by->can('shop.moderate')) {
            throw ValidationException::withMessages(['status' => 'Vous n\'avez pas le droit de modérer les avis.']);
        }
        $r->update(['status' => $approve ? 'approved' : 'rejected', 'moderated_by' => $by->id, 'moderated_at' => now(), 'moderation_note' => $note]);
        Audit::log($approve ? 'review.approved' : 'review.rejected', $r, ['product' => $r->product_id], $by->id);
    }

    // ---- Retours ----

    /** @param array<int, int> $quantities quantité retournée par ligne de commande */
    public function requestReturn(ShopOrder $order, User $user, array $quantities, string $reason): ReturnRequest
    {
        if ($order->status !== 'delivered' || (int) $user->client_id !== (int) $order->client_id) {
            throw ValidationException::withMessages(['return' => __('Un retour se demande sur une commande livrée.')]);
        }
        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => __('Indiquez le motif du retour.')]);
        }
        $lines = [];
        foreach ($order->items as $i) {
            $q = (int) ($quantities[$i->id] ?? 0);
            if ($q <= 0) {
                continue;
            }
            if ($q > $i->quantity - $this->returnedQty($i)) {
                throw ValidationException::withMessages(['items' => __('Quantité supérieure à la quantité livrée pour « :item ».', ['item' => $i->description])]);
            }
            $lines[$i->id] = $q;
        }
        if (! $lines) {
            throw ValidationException::withMessages(['items' => __('Choisissez au moins un article à retourner.')]);
        }

        return DB::transaction(function () use ($order, $user, $lines, $reason) {
            $r = ReturnRequest::query()->create(['number' => Sequence::next('return', 'RET'), 'shop_order_id' => $order->id, 'client_id' => $order->client_id, 'user_id' => $user->id, 'reason' => mb_substr($reason, 0, 190)]);
            foreach ($lines as $id => $q) {
                $r->items()->create(['shop_order_item_id' => $id, 'quantity' => $q]);
            }
            Audit::log('shop.return_requested', $r, ['order' => $order->number], $user->id);

            return $r;
        });
    }

    /** Retour accepté : avoir lié à la facture d'origine (TTC, au prix payé) et remise en stock. */
    public function decideReturn(ReturnRequest $r, bool $accept, User $by, ?string $note = null): void
    {
        if ($r->status !== 'requested') {
            throw ValidationException::withMessages(['status' => 'Ce retour a déjà été traité.']);
        }
        if (! $accept && blank($note)) {
            throw ValidationException::withMessages(['decision_note' => 'Indiquez le motif du refus.']);
        }
        DB::transaction(function () use ($r, $accept, $by, $note) {
            $order = $r->order()->with('invoice')->first();
            $amount = 0.0;
            $credit = null;
            if ($accept) {
                $location = StockLocation::default();
                foreach ($r->items()->with('orderItem.stockItem')->get() as $line) {
                    $i = $line->orderItem;
                    $amount += $line->quantity * (float) $i->unit_price;
                    if ($i->stockItem && $location) {
                        $sn = array_slice((array) ($i->serials ?? []), 0, $line->quantity);
                        $this->stock->receive($i->stockItem, $location, (float) $line->quantity, (float) $i->stockItem->avg_cost, 'return', $order, $by, $sn, 'Retour '.$r->number);
                    }
                }
                $rate = (float) $order->invoice->tax_rate;
                // Réduction éventuelle répartie au prorata, TVA comprise.
                $ratio = (float) $order->subtotal > 0 ? ((float) $order->subtotal - (float) $order->discount) / (float) $order->subtotal : 1;
                $amount = round($amount * $ratio * (1 + $rate / 100), 2);
                $credit = $this->invoices->creditNote($order->invoice, $amount, 'Retour '.$r->number.' : '.$r->reason, $by);
            }
            $r->update(['status' => $accept ? 'accepted' : 'rejected', 'amount' => $amount, 'credit_note_id' => $credit?->id, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
            Audit::log($accept ? 'shop.return_accepted' : 'shop.return_rejected', $r, ['amount' => $amount, 'credit_note' => $credit?->number], $by->id);
        });
    }

    public function returnedQty(ShopOrderItem $i): int
    {
        return (int) ReturnRequestItem::query()->where('shop_order_item_id', $i->id)
            ->whereHas('returnRequest', fn ($q) => $q->whereIn('status', ['requested', 'accepted']))->sum('quantity');
    }

    // ---- Documents ----

    public function orderPdf(ShopOrder $order): string
    {
        $order->loadMissing(['items', 'client', 'zone', 'invoice']);

        return BrandedPdf::render('pdf.shop-order', ['order' => $order], $order->locale);
    }

    public function warrantyPdf(ProductWarranty $w): string
    {
        $w->loadMissing(['client', 'product', 'orderItem.order']);

        return BrandedPdf::render('pdf.warranty', ['w' => $w], $w->orderItem->order->locale);
    }

    private function event(ShopOrder $order, string $status, ?string $note, ?int $userId): void
    {
        $order->events()->create(['status' => $status, 'note' => $note, 'user_id' => $userId]);
    }

    private function notifyBuyer(ShopOrder $order, string $kind): void
    {
        if ($kind === 'confirmed' && $order->client) {
            $this->safely(fn () => app(MessageService::class)->notify('order_confirmed', $order->client, ['reference' => $order->number, 'total' => money((float) $order->total, $order->currency, $order->locale)], $order, $order->locale));
        }
        $email = $order->user?->email ?? $order->client?->email;
        if ($email) {
            $this->safely(fn () => Notification::route('mail', $email)->notify(new ShopOrderNotification($order, $kind)));
        }
    }

    private function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
