@extends('layouts.site', ['title' => __('Devis :num', ['num' => $q->displayNumber()]), 'noindex' => true])

@section('content')
    <section class="wrap py-12">
        <div class="mx-auto max-w-4xl">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="eyebrow">{{ __('Devis') }} {{ $q->displayNumber() }}</p>
                    <h1 class="mt-2 h-section">{{ $q->title }}</h1>
                    <p class="mt-2 text-steel">{{ __('Pour') }} {{ $q->client->name }} · {{ __('valable jusqu\'au :date', ['date' => $q->valid_until?->format('d/m/Y')]) }}</p>
                </div>
                <a href="{{ lroute('quotes.public.pdf', ['token' => $token]) }}" class="btn-secondary" target="_blank"><x-lucide name="download" class="size-4" /> {{ __('Télécharger le PDF') }}</a>
            </div>

            <div class="mt-8 overflow-x-auto rounded-lg border border-line">
                <table class="w-full min-w-[640px] text-left text-[15px]">
                    <thead class="bg-mist text-[13px] text-steel"><tr><th class="px-4 py-3 font-semibold">{{ __('Désignation') }}</th><th class="px-4 py-3 text-right font-semibold">{{ __('Qté') }}</th><th class="px-4 py-3 text-right font-semibold">{{ __('Prix unitaire') }}</th><th class="px-4 py-3 text-right font-semibold">{{ __('Total HT') }}</th></tr></thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($q->items as $it)
                            <tr><td class="px-4 py-3">{{ $it->description }}@if ((float) $it->discount_pct)<span class="ml-2 text-[13px] text-deep">−{{ num((float) $it->discount_pct) }} %</span>@endif</td><td class="px-4 py-3 text-right">{{ num((float) $it->quantity, fmod((float) $it->quantity, 1) ? 2 : 0) }} {{ $it->unit }}</td><td class="px-4 py-3 text-right whitespace-nowrap">{{ money($it->unit_price, $q->currency) }}</td><td class="px-4 py-3 text-right whitespace-nowrap">{{ money($it->line_total, $q->currency) }}</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot class="text-[15px]">
                        @if ((float) $q->tax_rate > 0)
                        <tr><td colspan="3" class="px-4 pt-4 text-right text-steel">{{ __('Total HT') }}</td><td class="px-4 pt-4 text-right whitespace-nowrap">{{ money($q->subtotal, $q->currency) }}</td></tr>
                        <tr><td colspan="3" class="px-4 py-1 text-right text-steel">{{ __('TVA :rate %', ['rate' => num((float) $q->tax_rate)]) }}</td><td class="px-4 py-1 text-right whitespace-nowrap">{{ money($q->tax_total, $q->currency) }}</td></tr>
                        <tr><td colspan="3" class="px-4 pt-1 pb-4 text-right font-bold">{{ __('Total TTC') }}</td><td class="px-4 pt-1 pb-4 text-right font-display text-xl font-bold whitespace-nowrap text-deep">{{ money($q->total, $q->currency) }}</td></tr>
                        @else
                        <tr><td colspan="3" class="px-4 pt-4 pb-1 text-right font-bold">{{ __('Total') }}</td><td class="px-4 pt-4 pb-1 text-right font-display text-xl font-bold whitespace-nowrap text-deep">{{ money($q->total, $q->currency) }}</td></tr>
                        <tr><td colspan="4" class="px-4 pb-4 text-right text-[13px] text-steel">{{ __('TVA non applicable') }}</td></tr>
                        @endif
                    </tfoot>
                </table>
            </div>

            @if ($q->status === 'sent')
                <div class="mt-10 grid gap-6 md:grid-cols-2" x-data="{ choice: '{{ old('decision') }}' }">
                    <form method="post" action="{{ lroute('quotes.public.respond', ['token' => $token]) }}" class="card p-6">
                        @csrf <input type="hidden" name="decision" value="accept">
                        <h2 class="flex items-center gap-2 text-lg font-bold"><x-lucide name="circle-check" class="size-5 text-energy" /> {{ __('Accepter le devis') }}</h2>
                        <label for="acc-name" class="field-label mt-4">{{ __('Nom du signataire') }}</label>
                        <input id="acc-name" name="name" required class="input" value="{{ old('decision') === 'accept' ? old('name') : '' }}">
                        <label class="mt-4 flex items-start gap-3 text-[15px]"><input type="checkbox" name="confirm" value="1" required class="mt-1 size-4 accent-deep"><span>{{ __('Je confirme avoir lu le devis et j\'en accepte les conditions.') }}</span></label>
                        @if (old('decision') === 'accept')@foreach ($errors->all() as $e)<p class="field-error">{{ $e }}</p>@endforeach @endif
                        <button class="btn-primary mt-5 w-full" type="submit">{{ __('J\'accepte ce devis') }}</button>
                    </form>
                    <form method="post" action="{{ lroute('quotes.public.respond', ['token' => $token]) }}" class="card p-6">
                        @csrf <input type="hidden" name="decision" value="refuse">
                        <h2 class="flex items-center gap-2 text-lg font-bold"><x-lucide name="x" class="size-5 text-steel" /> {{ __('Refuser le devis') }}</h2>
                        <label for="ref-name" class="field-label mt-4">{{ __('Votre nom') }}</label>
                        <input id="ref-name" name="name" required class="input" value="{{ old('decision') === 'refuse' ? old('name') : '' }}">
                        <label for="ref-reason" class="field-label mt-4">{{ __('Motif du refus') }}</label>
                        <textarea id="ref-reason" name="reason" rows="3" required class="input" placeholder="{{ __('Prix, délai, solution technique… Votre retour nous aide à vous faire une meilleure proposition.') }}">{{ old('decision') === 'refuse' ? old('reason') : '' }}</textarea>
                        @if (old('decision') === 'refuse')@foreach ($errors->all() as $e)<p class="field-error">{{ $e }}</p>@endforeach @endif
                        <button class="btn-secondary mt-5 w-full" type="submit">{{ __('Refuser') }}</button>
                    </form>
                </div>
            @else
                <div class="mt-10 rounded-lg bg-mist p-6 text-[15px]">
                    @switch($q->status)
                        @case('accepted') @case('converted') <p><span class="badge-success">{{ __('Accepté') }}</span> {{ __('le :date par :name.', ['date' => $q->responded_at?->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i'), 'name' => $q->response_name]) }}</p> @break
                        @case('refused') <p><span class="badge-danger">{{ __('Refusé') }}</span> {{ __('le :date.', ['date' => $q->responded_at?->format('d/m/Y')]) }}</p> @break
                        @case('expired') <p><span class="badge-pending">{{ __('Expiré') }}</span> {{ __('Contactez-nous pour obtenir une version à jour.') }}</p> @break
                        @default <p>{{ __('Ce devis n\'attend pas de réponse.') }}</p>
                    @endswitch
                </div>
            @endif
        </div>
    </section>
@endsection
