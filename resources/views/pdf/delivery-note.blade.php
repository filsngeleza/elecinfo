<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8">@include('pdf._finance-style')</head>
<body>
    <table class="head" width="100%">
        <tr>
            <td width="55%"><img src="{{ $logo }}" style="height: 54px;" alt="ELECINFO"></td>
            <td width="45%" style="text-align: right;">
                <h1>{{ __('BON DE LIVRAISON') }}</h1>
                <div class="sora" style="font-size: 11pt; font-weight: 600;">{{ $bl->displayNumber() }}</div>
                <div class="muted">{{ __('Date') }} : {{ ($bl->delivered_on ?? $bl->created_at)->format('d/m/Y') }}</div>
                @if ($bl->status === 'draft')<div style="margin-top: 4px;"><span class="badge">{{ __('BROUILLON, NON VALABLE') }}</span></div>@endif
            </td>
        </tr>
    </table>

    @include('pdf._finance-parties', ['client' => $bl->client])

    <table class="plan" style="margin-top: 16px;">
        <tr><td width="30%" class="muted">{{ __('Commande') }}</td><td>{{ collect([$bl->quote?->displayNumber() ? __('Devis :ref', ['ref' => $bl->quote->displayNumber()]) : null, $bl->order_reference ? __('Bon de commande :ref', ['ref' => $bl->order_reference]) : null])->filter()->implode(' · ') ?: '—' }}</td></tr>
        <tr><td class="muted">{{ __('Facture') }}</td><td>{{ $bl->invoice?->number ?? '—' }}</td></tr>
        @if ($bl->delivery_address)<tr><td class="muted">{{ __('Lieu de livraison') }}</td><td>{{ $bl->delivery_address }}</td></tr>@endif
    </table>

    <table class="items">
        <thead><tr><th width="5%">#</th><th>{{ __('Désignation') }}</th><th class="r" width="12%">{{ __('Qté') }}</th><th width="10%">{{ __('Unité') }}</th><th width="18%">{{ __('Contrôle à la réception') }}</th></tr></thead>
        <tbody>
            @foreach ($bl->items as $i => $it)
                <tr><td>{{ $i + 1 }}</td><td>{{ $it->description }}</td><td class="r">{{ num((float) $it->quantity, fmod((float) $it->quantity, 1) ? 2 : 0) }}</td><td>{{ $it->unit }}</td><td>☐ {{ __('Conforme') }}</td></tr>
            @endforeach
        </tbody>
    </table>

    @if ($bl->notes)<div style="margin-top: 18px;"><strong>{{ __('Remarques') }}</strong><br>{!! nl2br(e($bl->notes)) !!}</div>@endif

    <table class="sign" width="100%" style="margin-top: 30px;">
        <tr>
            <td><strong>{{ __('Livré par ELECINFO') }}</strong><br><span class="muted">{{ __('Nom et signature') }}</span></td>
            <td><strong>{{ __('Reçu par le client') }}</strong><br>
                @if ($bl->status === 'delivered')<span style="color:#0B5E33;">{{ __('Réceptionné le :date par :name', ['date' => $bl->delivered_on?->format('d/m/Y'), 'name' => $bl->received_by]) }}</span>@else<span class="muted">{{ __('Date, nom, signature et réserves éventuelles') }}</span>@endif
            </td>
        </tr>
    </table>
</body>
</html>
