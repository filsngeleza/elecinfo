@extends('layouts.site', ['title' => __('Commander'), 'noindex' => true])

@section('content')
    @include('site.partials.page-hero', ['heading' => __('Commander'), 'crumbs' => [[__('Panier'), lroute('cart.show')], [__('Commander'), null]]])
    <section class="wrap py-12" x-data="{ mode: '{{ old('fulfilment', $zone ? 'delivery' : 'pickup') }}' }">
        @include('site.shop._errors')
        @if ($approval)
            <p class="mb-6 flex gap-3 rounded-md bg-mist p-4 text-[15px]"><x-lucide name="info" class="mt-0.5 size-5 shrink-0 text-energy" /> {{ __('Votre entreprise valide les commandes en interne : un responsable habilité devra approuver cette commande avant l\'émission de la facture.') }}</p>
        @endif
        <form method="post" action="{{ lroute('portal.checkout.place') }}" class="grid gap-10 lg:grid-cols-[1fr_360px]">
            @csrf
            <div class="space-y-8">
                <fieldset>
                    <legend class="text-lg font-bold">{{ __('Livraison ou retrait') }}</legend>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <label class="choice"><input type="radio" name="fulfilment" value="pickup" x-model="mode"> {{ __('Retrait à l\'agence (gratuit)') }}</label>
                        <label class="choice"><input type="radio" name="fulfilment" value="delivery" x-model="mode" @disabled($zones->isEmpty())> {{ __('Livraison') }}</label>
                    </div>
                    <p class="field-hint" x-show="mode === 'pickup'">{{ company('address') }}, {{ company('city') }}</p>
                    <div class="mt-4 space-y-4" x-show="mode === 'delivery'" x-cloak>
                        <div>
                            <label class="field-label" for="delivery_zone_id">{{ __('Zone de livraison') }}</label>
                            <select id="delivery_zone_id" name="delivery_zone_id" class="input" onchange="window.location = '{{ lroute('portal.checkout') }}?zone=' + this.value">
                                <option value="">{{ __('Choisir') }}</option>
                                @foreach ($zones as $z)<option value="{{ $z->id }}" @selected(old('delivery_zone_id', $zone?->id) == $z->id)>{{ $z->name }} : {{ money((float) $z->fee, 'USD') }} · {{ trans_choice(':count jour|:count jours', $z->delay_days, ['count' => $z->delay_days]) }}@if ($z->communes) ({{ implode(', ', $z->communes) }})@endif</option>@endforeach
                            </select>
                        </div>
                        <div><label class="field-label" for="delivery_address">{{ __('Adresse de livraison') }}</label><input id="delivery_address" name="delivery_address" maxlength="190" value="{{ old('delivery_address') }}" class="input" autocomplete="street-address"></div>
                        <div><label class="field-label" for="delivery_commune">{{ __('Commune') }}</label><input id="delivery_commune" name="delivery_commune" maxlength="80" value="{{ old('delivery_commune') }}" class="input"></div>
                    </div>
                </fieldset>
                <div><label class="field-label" for="contact_phone">{{ __('Téléphone de contact') }}</label><input id="contact_phone" name="contact_phone" type="tel" required value="{{ old('contact_phone', $user->phone) }}" class="input" placeholder="+243 8XX XXX XXX"></div>
                <fieldset>
                    <legend class="text-lg font-bold">{{ __('Paiement') }}</legend>
                    <div class="mt-3 grid gap-3">
                        @if ($online)<label class="choice"><input type="radio" name="payment_method" value="online" @checked(old('payment_method', 'online') === 'online')> {{ __('Paiement en ligne (mobile money ou carte) juste après la commande') }}</label>@endif
                        <label class="choice"><input type="radio" name="payment_method" value="offline" @checked(! $online || old('payment_method') === 'offline')> {{ __('Mobile money, virement ou espèces à l\'agence, avec la référence de la facture') }}</label>
                    </div>
                    <p class="field-hint">{{ __('La commande est préparée dès que la facture est réglée. Pas de paiement à la livraison.') }}</p>
                </fieldset>
                <div><label class="field-label" for="notes">{{ __('Remarque (facultatif)') }}</label><input id="notes" name="notes" maxlength="190" value="{{ old('notes') }}" class="input"></div>
                <label class="flex items-start gap-3 text-[15px]"><input type="checkbox" name="terms" value="1" required class="mt-1"> <span>{!! __('J\'accepte les :link.', ['link' => '<a href="'.lroute('terms').'" target="_blank">'.e(__('conditions générales de vente')).'</a>']) !!}</span></label>
            </div>

            <aside class="card h-fit space-y-4 p-6">
                <h2 class="text-lg font-bold">{{ __('Récapitulatif') }}</h2>
                <ul class="space-y-2 text-[15px]">@foreach ($t['lines'] as $l)<li class="flex justify-between gap-3"><span>{{ $l['quantity'] }} × {{ $l['product']->tr('name') }}</span><span class="shrink-0">{{ money($l['line_total'], 'USD') }}</span></li>@endforeach</ul>
                <dl class="space-y-2 border-t border-line pt-3 text-[15px]">
                    <div class="flex justify-between"><dt>{{ __('Sous-total HT') }}</dt><dd>{{ money($t['subtotal'], 'USD') }}</dd></div>
                    @if ($t['discount'] > 0)<div class="flex justify-between text-deep"><dt>{{ __('Réduction') }}</dt><dd>− {{ money($t['discount'], 'USD') }}</dd></div>@endif
                    <div class="flex justify-between" x-show="mode === 'delivery'"><dt>{{ __('Livraison') }}</dt><dd>{{ $zone ? money($t['delivery_fee'], 'USD') : __('selon la zone') }}</dd></div>
                    @if ($t['tax'] > 0)<div class="flex justify-between"><dt>{{ __('TVA') }}</dt><dd>{{ money($t['tax'], 'USD') }}</dd></div>@endif
                    <div class="flex justify-between border-t border-line pt-2 font-bold"><dt>{{ __('Total') }}</dt><dd x-text="mode === 'delivery' ? '{{ money($t['total'], 'USD') }}' : '{{ money($t['total'] - $t['delivery_fee'] - round($t['delivery_fee'] * $t['tax_rate'] / 100, 2), 'USD') }}'">{{ money($t['total'], 'USD') }}</dd></div>
                </dl>
                @if ($t['code_error'])<p class="field-error">{{ $t['code_error'] }}</p>@endif
                <button class="btn-primary w-full" type="submit">{{ $approval ? __('Envoyer pour validation') : __('Confirmer la commande') }}</button>
            </aside>
        </form>
    </section>
@endsection
