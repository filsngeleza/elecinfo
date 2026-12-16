@extends('portal.layout', ['title' => $q->displayNumber()])
@section('portal')
    <a href="{{ lroute('portal.dashboard') }}" class="text-sm no-underline">← {{ __('Tableau de bord') }}</a>
    <div class="mt-4 flex flex-wrap items-center gap-3"><h1 class="h-section">{{ __('Devis :num', ['num' => $q->displayNumber()]) }}</h1>@include('portal.status', ['s' => $q->status])</div>
    <p class="mt-2 text-steel">{{ $q->title }} · {{ money($q->total, $q->currency) }}@if ((float) $q->tax_rate > 0) {{ __('TTC') }}@endif</p>
    <div class="mt-8 overflow-x-auto rounded-lg border border-line">
        <table class="w-full min-w-[560px] text-left text-[15px]"><thead class="bg-mist text-[13px] text-steel"><tr><th class="px-4 py-3">{{ __('Désignation') }}</th><th class="px-4 py-3 text-right">{{ __('Qté') }}</th><th class="px-4 py-3 text-right">{{ (float) $q->tax_rate > 0 ? __('Total HT') : __('Montant') }}</th></tr></thead>
            <tbody class="divide-y divide-line">@foreach ($q->items as $it)<tr><td class="px-4 py-3">{{ $it->description }}</td><td class="px-4 py-3 text-right">{{ num((float) $it->quantity, fmod((float) $it->quantity, 1) ? 2 : 0) }} {{ $it->unit }}</td><td class="px-4 py-3 text-right whitespace-nowrap">{{ money($it->line_total, $q->currency) }}</td></tr>@endforeach</tbody>
        </table>
    </div>
    @if ($q->status === 'sent')
        <p class="mt-6 rounded-md bg-signal/10 p-4 text-[15px]">{{ __('Pour accepter ou refuser ce devis, utilisez le lien sécurisé reçu par e-mail. Vous ne le retrouvez pas ? Contactez-nous.') }}</p>
    @endif
@endsection
