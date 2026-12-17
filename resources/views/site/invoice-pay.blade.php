@extends('layouts.site', ['title' => __('Facture :num', ['num' => $inv->number]), 'noindex' => true])

@php($pay = (array) settings('payment'))
@section('content')
    <section class="wrap py-12">
        <div class="mx-auto max-w-3xl">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="eyebrow">{{ __('Facture') }} {{ $inv->number }}</p>
                    <h1 class="mt-2 h-section">{{ $inv->title }}</h1>
                    <p class="mt-2 text-steel">{{ __('Pour') }} {{ $inv->client->name }} · {{ __('émise le :date', ['date' => $inv->issued_on->format('d/m/Y')]) }}@if ($inv->due_on) · {{ __('échéance le :date', ['date' => $inv->due_on->format('d/m/Y')]) }}@endif</p>
                </div>
                <a href="{{ $pdfUrl }}" class="btn-secondary" target="_blank"><x-lucide name="download" class="size-4" /> {{ __('Télécharger le PDF') }}</a>
            </div>

            <div class="mt-8 grid gap-4 sm:grid-cols-3">
                <div class="card p-5"><p class="text-[13px] text-steel">{{ __('Montant à payer') }}</p><p class="mt-1 font-display text-xl font-bold">{{ money($inv->amountDue(), $inv->currency) }}</p></div>
                <div class="card p-5"><p class="text-[13px] text-steel">{{ __('Déjà réglé') }}</p><p class="mt-1 font-display text-xl font-bold">{{ money((float) $inv->paid_total + (float) $inv->credited_total, $inv->currency) }}</p></div>
                <div class="card p-5"><p class="text-[13px] text-steel">{{ __('Reste à payer') }}</p><p class="mt-1 font-display text-xl font-bold text-deep">{{ money(max(0, (float) $inv->balance), $inv->currency) }}</p></div>
            </div>

            @if ((float) $inv->balance <= 0)
                <div class="mt-8 rounded-lg bg-mist p-6 text-[15px]"><span class="badge-success">{{ __('Payée') }}</span> {{ __('Cette facture est entièrement réglée. Merci.') }}</div>
            @else
                @if ($online)
                    <div class="mt-10 grid gap-6 {{ count($methods) > 1 ? 'md:grid-cols-2' : '' }}">
                        @if (in_array('mobile_money', $methods, true))
                            <form method="post" action="{{ $startUrl }}" class="card p-6">
                                @csrf <input type="hidden" name="method" value="mobile_money">
                                <h2 class="flex items-center gap-2 text-lg font-bold"><x-lucide name="smartphone" class="size-5 text-energy" /> {{ __('Payer par mobile money') }}</h2>
                                <label for="operator" class="field-label mt-4">{{ __('Opérateur') }}</label>
                                <select id="operator" name="operator" class="input" required>@foreach (config('payments.mobile_operators') as $k => $label)<option value="{{ $k }}" @selected(old('operator') === $k)>{{ $label }}</option>@endforeach</select>
                                <label for="phone" class="field-label mt-4">{{ __('Numéro de téléphone') }}</label>
                                <input id="phone" name="phone" type="tel" inputmode="tel" required class="input" placeholder="+243 8…" value="{{ old('phone') }}">
                                @if (old('method') === 'mobile_money')@foreach ($errors->all() as $e)<p class="field-error">{{ $e }}</p>@endforeach @endif
                                <button class="btn-primary mt-5 w-full" type="submit">{{ __('Payer :amount', ['amount' => money($inv->balance, $inv->currency)]) }}</button>
                                <p class="mt-3 text-[13px] text-steel">{{ __('Vous recevrez une demande de confirmation sur votre téléphone.') }}</p>
                            </form>
                        @endif
                        @if (in_array('card', $methods, true))
                            <form method="post" action="{{ $startUrl }}" class="card p-6">
                                @csrf <input type="hidden" name="method" value="card">
                                <h2 class="flex items-center gap-2 text-lg font-bold"><x-lucide name="credit-card" class="size-5 text-energy" /> {{ __('Payer par carte Visa ou Mastercard') }}</h2>
                                <p class="mt-4 text-[15px] text-steel">{{ __('Vous êtes redirigé vers la page sécurisée de notre prestataire de paiement. Vos données de carte ne transitent pas par ELECINFO.') }}</p>
                                @if (old('method') === 'card')@foreach ($errors->all() as $e)<p class="field-error">{{ $e }}</p>@endforeach @endif
                                <button class="btn-primary mt-5 w-full" type="submit">{{ __('Payer :amount', ['amount' => money($inv->balance, $inv->currency)]) }}</button>
                            </form>
                        @endif
                    </div>
                @endif

                <div class="mt-10">
                    <h2 class="text-lg font-bold">{{ $online ? __('Autres moyens de paiement') : __('Comment régler cette facture') }}</h2>
                    <div class="mt-4 grid gap-4 md:grid-cols-3">
                        @if (! empty($pay['bank']))<div class="card p-5"><h3 class="font-semibold">{{ __('Virement bancaire') }}</h3><p class="mt-2 text-[15px] text-steel">{!! nl2br(e($pay['bank'])) !!}</p></div>@endif
                        @if (! empty($pay['mobile_money']))<div class="card p-5"><h3 class="font-semibold">{{ __('Mobile money') }}</h3><p class="mt-2 text-[15px] text-steel">{!! nl2br(e($pay['mobile_money'])) !!}</p></div>@endif
                        <div class="card p-5"><h3 class="font-semibold">{{ __('Espèces') }}</h3><p class="mt-2 text-[15px] text-steel">{{ __('À notre bureau : :address. Un reçu vous est remis.', ['address' => company('address').', '.company('city')]) }}</p></div>
                    </div>
                    <p class="mt-4 text-[15px] text-steel">{{ __('Indiquez la référence :num avec votre paiement pour qu\'il soit rapproché de cette facture.', ['num' => $inv->number]) }}</p>
                </div>
            @endif
        </div>
    </section>
@endsection
