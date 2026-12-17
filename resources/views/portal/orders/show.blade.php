@extends('portal.layout', ['title' => $order->number])
@section('portal')
    <a href="{{ lroute('portal.orders.index') }}" class="text-sm no-underline">← {{ __('Mes commandes') }}</a>
    <div class="mt-4 flex flex-wrap items-center gap-3"><h1 class="h-section">{{ __('Commande :ref', ['ref' => $order->number]) }}</h1><span class="badge-info">{{ $order->statusLabel() }}</span></div>
    <p class="mt-2 text-steel">{{ $order->created_at->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i') }} · {{ $order->fulfilment === 'delivery' ? __('Livraison') : __('Retrait à l\'agence') }}@if ($order->user) · {{ __('par :name', ['name' => $order->user->name]) }}@endif</p>
    @include('site.shop._errors')

    @if ($canApprove)
        <form method="post" action="{{ lroute('portal.orders.approve', $order) }}" class="card mt-6 space-y-3 p-5">
            @csrf
            <p class="font-semibold">{{ __('Cette commande attend votre validation.') }}</p>
            <label class="field-label" for="note">{{ __('Remarque (facultatif)') }}</label><input id="note" name="note" maxlength="190" class="input">
            <div class="flex gap-2"><button class="btn-primary" name="decision" value="approve" type="submit">{{ __('Valider la commande') }}</button><button class="btn-secondary" name="decision" value="reject" type="submit">{{ __('Refuser') }}</button></div>
        </form>
    @endif

    @if ($order->status === 'awaiting_payment' && $order->invoice)
        <div class="card mt-6 p-5">
            <p class="font-semibold">{{ __('Facture :number : :amount à régler', ['number' => $order->invoice->number, 'amount' => money((float) $order->invoice->balance, $order->currency)]) }}</p>
            <p class="mt-1 text-[15px] text-steel">{{ __('Réglez par mobile money, virement ou espèces à l\'agence en indiquant la référence de la facture. La préparation commence dès réception du paiement.') }}</p>
            @if ($payLink)<a href="{{ $payLink }}" class="btn-primary btn-sm mt-3">{{ __('Voir et régler la facture') }}</a>@endif
        </div>
    @endif

    <div class="mt-8 grid gap-8 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <table class="w-full text-left text-[15px]">
                <thead class="text-sm text-steel"><tr><th class="py-2">{{ __('Article') }}</th><th class="text-right">{{ __('Qté') }}</th><th class="text-right">{{ __('Total HT') }}</th></tr></thead>
                <tbody class="divide-y divide-line border-y border-line">
                    @foreach ($order->items as $i)<tr><td class="py-3">{{ $i->description }}@if ($i->serials)<br><span class="text-sm text-steel">{{ __('N° de série') }} : {{ implode(', ', $i->serials) }}</span>@endif</td><td class="text-right">{{ $i->quantity }}</td><td class="text-right">{{ money((float) $i->line_total, $order->currency) }}</td></tr>@endforeach
                </tbody>
            </table>
            <dl class="mt-4 ml-auto max-w-xs space-y-1 text-[15px]">
                <div class="flex justify-between"><dt>{{ __('Sous-total HT') }}</dt><dd>{{ money((float) $order->subtotal, $order->currency) }}</dd></div>
                @if ((float) $order->discount > 0)<div class="flex justify-between"><dt>{{ __('Réduction') }}</dt><dd>− {{ money((float) $order->discount, $order->currency) }}</dd></div>@endif
                @if ((float) $order->delivery_fee > 0)<div class="flex justify-between"><dt>{{ __('Livraison') }}</dt><dd>{{ money((float) $order->delivery_fee, $order->currency) }}</dd></div>@endif
                @if ((float) $order->tax > 0)<div class="flex justify-between"><dt>{{ __('TVA') }}</dt><dd>{{ money((float) $order->tax, $order->currency) }}</dd></div>@endif
                <div class="flex justify-between border-t border-line pt-1 font-bold"><dt>{{ __('Total') }}</dt><dd>{{ money((float) $order->total, $order->currency) }}</dd></div>
            </dl>

            @if ($returnable->isNotEmpty())
                <form method="post" action="{{ lroute('portal.orders.return', $order) }}" class="card mt-10 space-y-4 p-5">
                    @csrf
                    <h2 class="text-lg font-bold">{{ __('Demander un retour') }}</h2>
                    @foreach ($order->items->whereIn('id', $returnable->keys()) as $i)
                        <div class="flex items-center justify-between gap-3"><label for="r{{ $i->id }}" class="text-[15px]">{{ $i->description }}</label><input id="r{{ $i->id }}" name="quantities[{{ $i->id }}]" type="number" min="0" max="{{ $returnable[$i->id] }}" value="0" class="input w-20"></div>
                    @endforeach
                    <div><label class="field-label" for="reason">{{ __('Motif du retour') }}</label><input id="reason" name="reason" maxlength="190" required class="input"></div>
                    <button class="btn-secondary btn-sm" type="submit">{{ __('Envoyer la demande') }}</button>
                </form>
            @endif
            @foreach ($order->returns as $r)
                <p class="mt-4 text-[15px]">{{ __('Retour :number', ['number' => $r->number]) }} : {{ __(\App\Models\ReturnRequest::STATUSES[$r->status] ?? $r->status) }}@if ($r->creditNote) · {{ __('avoir :number de :amount', ['number' => $r->creditNote->number, 'amount' => money((float) $r->amount, $order->currency)]) }}@endif @if ($r->decision_note) · {{ $r->decision_note }}@endif</p>
            @endforeach
        </div>
        <aside class="space-y-4">
            <div class="card p-5 text-[15px]">
                <a href="{{ lroute('portal.orders.pdf', $order) }}" target="_blank"><x-lucide name="download" class="inline size-4" /> {{ __('Bon de commande (PDF)') }}</a>
                @foreach ($warranties as $w)<p class="mt-2"><a href="{{ lroute('portal.warranty', $w) }}" target="_blank"><x-lucide name="badge-check" class="inline size-4" /> {{ __('Garantie :number', ['number' => $w->number]) }}</a> <span class="text-sm text-steel">{{ __('jusqu\'au :date', ['date' => $w->ends_on->format('d/m/Y')]) }}</span></p>@endforeach
            </div>
            <div class="card p-5">
                <p class="font-semibold">{{ __('Suivi') }}</p>
                <ol class="mt-3 space-y-3 border-l-2 border-energy/30 pl-4 text-[15px]">
                    @foreach ($order->events as $e)<li><p class="text-sm text-steel">{{ $e->created_at->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i') }}</p><p class="font-semibold">{{ __(\App\Models\ShopOrder::STATUSES[$e->status] ?? $e->status) }}</p>@if ($e->note)<p>{{ $e->note }}</p>@endif</li>@endforeach
                </ol>
            </div>
        </aside>
    </div>
@endsection
