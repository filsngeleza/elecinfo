<?php

namespace App\Services;

use App\Models\Client;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * Prix de vente (M06), hors taxes, en USD.
 * Prix appliqué = le plus bas entre : prix catalogue, prix promotionnel en cours (dates évaluées à la requête),
 * prix négocié du client connecté (grille du client, sinon grille de son segment ; prix par produit ou remise générale).
 */
class ShopPricing
{
    /** @return array{price: float, base: float, promo: bool, negotiated: bool} */
    public function priceFor(Product $p, ?Client $client = null): array
    {
        $base = (float) $p->price;
        $price = $base;
        $promo = false;
        $negotiated = false;
        if ($p->promoActive()) {
            $price = (float) $p->promo_price;
            $promo = true;
        }
        if ($client && ($n = $this->negotiated($p, $client)) !== null && $n < $price) {
            $price = $n;
            $negotiated = true;
            $promo = false;
        }

        return ['price' => round($price, 2), 'base' => round($base, 2), 'promo' => $promo, 'negotiated' => $negotiated];
    }

    /** @var array<int, Collection> */
    private array $lists = [];

    private function negotiated(Product $p, Client $client): ?float
    {
        $this->lists[$client->id] ??= PriceList::query()->where('active', true)
            ->where(fn ($q) => $q->where('client_id', $client->id)->when($client->segment, fn ($q) => $q->orWhere(fn ($q) => $q->whereNull('client_id')->where('segment', $client->segment))))
            ->orderByRaw('CASE WHEN client_id IS NULL THEN 1 ELSE 0 END')->get();
        foreach ($this->lists[$client->id] as $list) {
            $item = PriceListItem::query()->where('price_list_id', $list->id)->where('product_id', $p->id)->value('price');
            if ($item !== null) {
                return (float) $item;
            }
            if ($list->discount_pct) {
                return round((float) $p->price * (1 - (float) $list->discount_pct / 100), 2);
            }
        }

        return null;
    }
}
