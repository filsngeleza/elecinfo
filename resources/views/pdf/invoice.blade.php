@php
    $titles = ['proforma' => __('FACTURE PRO FORMA'), 'deposit' => __('FACTURE D\'ACOMPTE'), 'final' => __('FACTURE'), 'credit_note' => __('AVOIR')];
    $cur = $inv->currency;
    $hasDiscount = $inv->items->contains(fn ($i) => (float) $i->discount_pct > 0);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8">@include('pdf._finance-style')</head>
<body>
    <table class="head" width="100%">
        <tr>
            <td width="55%"><img src="{{ $logo }}" style="height: 54px;" alt="ELECINFO"></td>
            <td width="45%" style="text-align: right;">
                <h1>{{ $titles[$inv->type] }}</h1>
                <div class="sora" style="font-size: 11pt; font-weight: 600;">{{ $inv->displayNumber() }}</div>
                <div class="muted">{{ __('Date') }} : {{ ($inv->issued_on ?? $inv->created_at)->format('d/m/Y') }}</div>
                @if ($inv->due_on && in_array($inv->type, ['deposit', 'final'], true))<div class="muted">{{ __('Échéance') }} : {{ $inv->due_on->format('d/m/Y') }}</div>@endif
                @if ($inv->isDraft())<div style="margin-top: 4px;"><span class="badge">{{ __('BROUILLON, NON VALABLE') }}</span></div>@endif
            </td>
        </tr>
    </table>

    @include('pdf._finance-parties', ['client' => $inv->client])

    <h2 style="font-size: 12pt; margin: 22px 0 0;">{{ $inv->title }}</h2>
    @if ($inv->quote)<div class="muted">{{ __('Référence devis : :ref', ['ref' => $inv->quote->displayNumber()]) }}</div>@endif
    @if ($inv->isCreditNote() && $inv->original)<div class="muted">{{ __('Avoir sur la facture :num du :date', ['num' => $inv->original->number, 'date' => $inv->original->issued_on?->format('d/m/Y')]) }}</div>@endif
    @if ($inv->type === 'proforma')<div class="muted">{{ __('Document sans valeur comptable, établi pour information ou pour l\'obtention d\'un financement.') }}</div>@endif

    <table class="items">
        <thead><tr><th width="4%">#</th><th>{{ __('Désignation') }}</th><th class="r" width="9%">{{ __('Qté') }}</th><th width="8%">{{ __('Unité') }}</th><th class="r" width="15%">{{ __('Prix unitaire') }}</th>@if ($hasDiscount)<th class="r" width="8%">{{ __('Remise') }}</th>@endif<th class="r" width="16%">{{ (float) $inv->tax_rate > 0 ? __('Total HT') : __('Montant') }}</th></tr></thead>
        <tbody>
            @foreach ($inv->items as $i => $it)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $it->description }}</td>
                    <td class="r">{{ num((float) $it->quantity, fmod((float) $it->quantity, 1) ? 2 : 0) }}</td>
                    <td>{{ $it->unit }}</td>
                    <td class="r">{{ money($it->unit_price, $cur) }}</td>
                    @if ($hasDiscount)<td class="r">{{ (float) $it->discount_pct ? num((float) $it->discount_pct, 0).' %' : '' }}</td>@endif
                    <td class="r">{{ money($it->line_total, $cur) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        @if ((float) $inv->tax_rate > 0)
            <tr><td>{{ __('Total HT') }}</td><td class="r">{{ money($inv->subtotal, $cur) }}</td></tr>
            <tr><td>{{ __('TVA :rate %', ['rate' => num((float) $inv->tax_rate, (float) $inv->tax_rate == (int) $inv->tax_rate ? 0 : 2)]) }}</td><td class="r">{{ money($inv->tax_total, $cur) }}</td></tr>
            <tr @if (! (float) $inv->deposits_deducted) class="grand" @endif><td>{{ __('Total TTC') }}</td><td class="r">{{ money($inv->total, $cur) }}</td></tr>
        @else
            <tr @if (! (float) $inv->deposits_deducted) class="grand" @endif><td>{{ __('Total') }}</td><td class="r">{{ money($inv->total, $cur) }}</td></tr>
        @endif
        @foreach ($inv->depositDeductions as $d)
            <tr><td>{{ __('Acompte :num', ['num' => $d->deposit?->number]) }}</td><td class="r">− {{ money($d->amount, $cur) }}</td></tr>
        @endforeach
        @if ((float) $inv->deposits_deducted)
            <tr class="grand"><td>{{ __('Net à payer') }}</td><td class="r">{{ money($inv->amountDue(), $cur) }}</td></tr>
        @endif
        @if ((float) $inv->tax_rate == 0)<tr><td colspan="2" class="r muted">{{ __('TVA non applicable') }}</td></tr>@endif
        @if ($cur !== 'USD' && $inv->exchange_rate)<tr><td colspan="2" class="r muted">{{ __('Taux appliqué : 1 USD = :rate CDF', ['rate' => num((float) $inv->exchange_rate, 2)]) }}</td></tr>@endif
    </table>

    @if (in_array($inv->type, ['deposit', 'final'], true) && ! $inv->isDraft() && ((float) $inv->paid_total > 0 || (float) $inv->credited_total > 0))
        <table class="totals">
            @if ((float) $inv->paid_total > 0)<tr><td>{{ __('Déjà réglé') }}</td><td class="r">− {{ money($inv->paid_total, $cur) }}</td></tr>@endif
            @if ((float) $inv->credited_total > 0)<tr><td>{{ __('Avoirs') }}</td><td class="r">− {{ money($inv->credited_total, $cur) }}</td></tr>@endif
            <tr><td><strong>{{ __('Reste à payer') }}</strong></td><td class="r"><strong>{{ money(max(0, (float) $inv->balance), $cur) }}</strong></td></tr>
        </table>
    @endif

    @if ($inv->schedules->isNotEmpty())
        <div style="page-break-inside: avoid;">
        <h3>{{ __('Échéancier de paiement') }}</h3>
        <table class="plan">
            @foreach ($inv->schedules as $s)
                <tr><td>{{ $s->label }}</td><td class="muted">{{ $s->due_on->format('d/m/Y') }}</td><td class="r" style="font-weight: bold;">{{ money($s->amount, $cur) }}</td></tr>
            @endforeach
        </table>
        </div>
    @endif

    @if ($inv->isCreditNote() && $inv->reason)
        <h3>{{ __('Motif') }}</h3><div>{!! nl2br(e($inv->reason)) !!}</div>
    @endif

    @php($pay = (array) settings('payment'))
    @if (in_array($inv->type, ['deposit', 'final', 'proforma'], true) && (! empty($pay['bank']) || ! empty($pay['mobile_money'])))
        <div style="page-break-inside: avoid;">
        <h3>{{ __('Modalités de règlement') }}</h3>
        <table class="plan">
            @if (! empty($pay['bank']))<tr><td width="28%"><strong>{{ __('Virement bancaire') }}</strong></td><td>{!! nl2br(e($pay['bank'])) !!}</td></tr>@endif
            @if (! empty($pay['mobile_money']))<tr><td width="28%"><strong>{{ __('Mobile money') }}</strong></td><td>{!! nl2br(e($pay['mobile_money'])) !!}</td></tr>@endif
            <tr><td colspan="2" class="muted">{{ __('Indiquez la référence :num avec votre paiement. Un reçu vous est remis pour chaque règlement.', ['num' => $inv->displayNumber()]) }}</td></tr>
        </table>
        </div>
    @endif

    @if ($inv->notes)<div style="margin-top: 18px;"><strong>{{ __('Remarques') }}</strong><br>{!! nl2br(e($inv->notes)) !!}</div>@endif
</body>
</html>
