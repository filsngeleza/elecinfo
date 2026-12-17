<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8">@include('pdf._finance-style')</head>
<body>
    <table class="head" width="100%">
        <tr>
            <td width="55%"><img src="{{ $logo }}" style="height: 54px;" alt="ELECINFO"></td>
            <td width="45%" style="text-align: right;">
                <h1>{{ __('REÇU') }}</h1>
                <div class="sora" style="font-size: 11pt; font-weight: 600;">{{ $p->reference }}</div>
                <div class="muted">{{ __('Date') }} : {{ $p->received_on->format('d/m/Y') }}</div>
            </td>
        </tr>
    </table>

    @if ($p->client)
        @include('pdf._finance-parties', ['client' => $p->client])
    @else
        @include('pdf._finance-parties', ['client' => new \App\Models\Client(['name' => $p->payer_name ?: '—'])])
    @endif

    <table class="plan" style="margin-top: 20px;">
        <tr><td width="35%" class="muted">{{ __('Montant reçu') }}</td><td><strong style="font-size: 13pt;">{{ money($p->amount, $p->currency) }}</strong></td></tr>
        <tr><td class="muted">{{ __('Mode de paiement') }}</td><td>{{ __(\App\Models\Payment::METHODS[$p->method] ?? $p->method) }}</td></tr>
        @if ($p->external_reference)<tr><td class="muted">{{ __('Référence') }}</td><td>{{ $p->external_reference }}</td></tr>@endif
        @if ($p->payer_name)<tr><td class="muted">{{ __('Payé par') }}</td><td>{{ $p->payer_name }}</td></tr>@endif
        @foreach ($p->allocations as $a)
            <tr><td class="muted">{{ __('Affecté à la facture') }}</td><td>{{ $a->invoice->number }} : {{ money($a->invoice_amount, $a->invoice->currency) }}</td></tr>
        @endforeach
    </table>

    <table class="sign" width="100%" style="margin-top: 30px;">
        <tr>
            <td><strong>{{ __('Reçu par ELECINFO') }}</strong><br><span class="muted">{{ $p->recorder?->name ?? __('Paiement en ligne') }}</span></td>
            <td></td>
        </tr>
    </table>
</body>
</html>
