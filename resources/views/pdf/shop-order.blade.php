<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8">@include('pdf._finance-style')</head>
<body>
    <table class="head" width="100%">
        <tr>
            <td width="55%"><img src="{{ $logo }}" style="height: 54px;" alt="ELECINFO"></td>
            <td width="45%" style="text-align: right;">
                <h1>{{ __('BON DE COMMANDE') }}</h1>
                <div class="sora" style="font-size: 11pt; font-weight: 600;">{{ $order->number }}</div>
                <div class="muted">{{ __('Date') }} : {{ $order->created_at->timezone(config('elecinfo.timezone'))->format('d/m/Y') }}</div>
                <div class="muted">{{ __('Statut') }} : {{ $order->statusLabel() }}</div>
            </td>
        </tr>
    </table>

    @include('pdf._finance-parties', ['client' => $order->client])

    <table class="plan" style="margin-top: 16px;">
        <tr><td width="30%" class="muted">{{ __('Mode de remise') }}</td><td>{{ $order->fulfilment === 'delivery' ? __('Livraison') : __('Retrait à l\'agence') }}</td></tr>
        @if ($order->fulfilment === 'delivery')<tr><td class="muted">{{ __('Adresse de livraison') }}</td><td>{{ $order->delivery_address }}@if ($order->delivery_commune), {{ $order->delivery_commune }}@endif @if ($order->zone) ({{ $order->zone->name }})@endif</td></tr>@endif
        <tr><td class="muted">{{ __('Téléphone') }}</td><td>{{ $order->contact_phone }}</td></tr>
        <tr><td class="muted">{{ __('Facture') }}</td><td>{{ $order->invoice?->number ?? '—' }}</td></tr>
    </table>

    <table class="items">
        <thead><tr><th width="5%">#</th><th>{{ __('Désignation') }}</th><th class="r" width="9%">{{ __('Qté') }}</th><th class="r" width="16%">{{ __('Prix unitaire HT') }}</th><th class="r" width="16%">{{ __('Total HT') }}</th></tr></thead>
        <tbody>
            @foreach ($order->items as $n => $it)
                <tr><td>{{ $n + 1 }}</td><td>{{ $it->description }}@if ($it->warranty_months)<br><span class="muted">{{ __('Garantie :n mois', ['n' => $it->warranty_months]) }}</span>@endif</td><td class="r">{{ $it->quantity }}</td><td class="r">{{ money((float) $it->unit_price, $order->currency) }}</td><td class="r">{{ money((float) $it->line_total, $order->currency) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td class="muted">{{ __('Sous-total HT') }}</td><td class="r">{{ money((float) $order->subtotal, $order->currency) }}</td></tr>
        @if ((float) $order->discount > 0)<tr><td class="muted">{{ __('Réduction') }}</td><td class="r">− {{ money((float) $order->discount, $order->currency) }}</td></tr>@endif
        @if ((float) $order->delivery_fee > 0)<tr><td class="muted">{{ __('Livraison') }}</td><td class="r">{{ money((float) $order->delivery_fee, $order->currency) }}</td></tr>@endif
        @if ((float) $order->tax > 0)<tr><td class="muted">{{ __('TVA') }}</td><td class="r">{{ money((float) $order->tax, $order->currency) }}</td></tr>@endif
        <tr class="grand"><td>{{ __('Total') }}</td><td class="r">{{ money((float) $order->total, $order->currency) }}</td></tr>
    </table>

    <p class="muted" style="margin-top: 24px;">{{ __('La commande est préparée après paiement complet de la facture. Les conditions générales de vente s\'appliquent.') }}</p>
</body>
</html>
