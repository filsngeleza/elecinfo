@extends('layouts.site', ['title' => __('Panier'), 'noindex' => true])

@section('content')
    @include('site.partials.page-hero', ['heading' => __('Panier'), 'crumbs' => [[__('Boutique'), lroute('shop.index')], [__('Panier'), null]]])
    <section class="wrap py-12">
        @include('site.shop._errors')
        @if (! $t || ! $t['lines'])
            @include('site.partials.empty', ['icon' => 'shopping-cart', 'title' => __('Votre panier est vide'), 'text' => __('Votre panier est conservé 30 jours sur votre compte.'), 'action' => '<a class="btn-primary" href="'.lroute('shop.index').'">'.e(__('Voir la boutique')).'</a>'])
        @else
            <div class="grid gap-10 lg:grid-cols-[1fr_340px]">
                <form method="post" action="{{ lroute('cart.update') }}">
                    @csrf @method('put')
                    <ul class="divide-y divide-line border-y border-line">
                        @foreach ($t['lines'] as $l)
                            @php $p = $l['product']; @endphp
                            <li class="flex flex-wrap items-center gap-4 py-4">
                                <div class="size-16 shrink-0 overflow-hidden rounded bg-mist">@if ($p->image)<img src="{{ $p->image->url(160) }}" alt="" class="size-full object-contain">@endif</div>
                                <div class="min-w-48 flex-1">
                                    <a href="{{ lroute('shop.show', $p->slugFor()) }}" class="font-semibold text-navy no-underline">{{ $p->tr('name') }}</a>
                                    <p class="text-sm">{{ money($l['unit_price'], 'USD') }} @if ($l['promo'] || $l['negotiated'])<s class="text-steel">{{ money($l['base'], 'USD') }}</s>@endif · @include('site.shop._availability', ['a' => $l['availability']])</p>
                                    @unless ($l['availability']['orderable'])<p class="field-error">{{ __('Ce produit n\'est plus disponible à la commande : retirez-le du panier.') }}</p>@endunless
                                </div>
                                <label class="sr-only" for="q{{ $p->id }}">{{ __('Quantité') }}</label>
                                <input id="q{{ $p->id }}" name="quantities[{{ $p->id }}]" type="number" min="0" max="999" value="{{ $l['quantity'] }}" class="input w-20">
                                <p class="w-28 text-right font-semibold">{{ money($l['line_total'], 'USD') }}</p>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-sm text-steel">{{ __('Mettez la quantité à 0 pour retirer un article.') }}</p>
                    <button class="btn-secondary btn-sm mt-4" type="submit">{{ __('Mettre à jour le panier') }}</button>
                </form>

                <aside class="card h-fit space-y-4 p-6">
                    <form method="post" action="{{ lroute('cart.code') }}" class="flex gap-2">
                        @csrf
                        <label class="sr-only" for="code">{{ __('Code de réduction') }}</label>
                        <input id="code" name="code" value="{{ $cart->discount_code }}" class="input" placeholder="{{ __('Code de réduction') }}">
                        <button class="btn-secondary btn-sm" type="submit">{{ __('Appliquer') }}</button>
                    </form>
                    @if ($t['code_error'])<p class="field-error">{{ $t['code_error'] }}</p>@endif
                    <dl class="space-y-2 text-[15px]">
                        <div class="flex justify-between"><dt>{{ __('Sous-total HT') }}</dt><dd>{{ money($t['subtotal'], 'USD') }}</dd></div>
                        @if ($t['discount'] > 0)<div class="flex justify-between text-deep"><dt>{{ __('Réduction (:code)', ['code' => $t['code']->code]) }}</dt><dd>− {{ money($t['discount'], 'USD') }}</dd></div>@endif
                        @if ($t['tax'] > 0)<div class="flex justify-between"><dt>{{ __('TVA (:rate %)', ['rate' => num($t['tax_rate'], 0)]) }}</dt><dd>{{ money($t['tax'], 'USD') }}</dd></div>@endif
                        <div class="flex justify-between border-t border-line pt-2 font-bold"><dt>{{ __('Total') }}</dt><dd>{{ money($t['total'], 'USD') }}</dd></div>
                    </dl>
                    <p class="text-[13px] text-steel">{{ __('Frais de livraison calculés à l\'étape suivante selon votre commune. Retrait gratuit à l\'agence.') }}</p>
                    @auth
                        <a href="{{ lroute('portal.checkout') }}" class="btn-primary w-full">{{ __('Commander') }}</a>
                    @else
                        <a href="{{ lroute('login') }}" class="btn-primary w-full">{{ __('Se connecter pour commander') }}</a>
                        <p class="text-[13px] text-steel">{{ __('Votre panier sera conservé après connexion ou inscription.') }}</p>
                    @endauth
                </aside>
            </div>
        @endif
    </section>
@endsection
