{{-- Prix affiché : promotion barrée, prix négocié, ou « prix sur demande ». $p produit, $price résultat de ShopPricing::priceFor. --}}
@if ($p->show_price && $p->price)
    <span class="font-semibold text-deep">{{ money($price['price'], $p->currency) }}</span>
    @if ($price['promo'] || $price['negotiated'])<s class="ml-1 text-sm text-steel">{{ money($price['base'], $p->currency) }}</s>@endif
    @if ($price['promo'])<span class="ml-1 rounded bg-signal px-1.5 py-0.5 text-[12px] font-bold text-navy">{{ __('Promo') }}</span>@endif
    @if ($price['negotiated'])<span class="ml-1 rounded bg-deep/10 px-1.5 py-0.5 text-[12px] font-bold text-deep">{{ __('Votre prix') }}</span>@endif
@else
    <span class="font-semibold text-deep">{{ __('Prix sur demande') }}</span>
@endif
