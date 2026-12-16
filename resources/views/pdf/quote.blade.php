<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<style>
    @font-face { font-family: 'Sora'; font-weight: 700; src: url('{{ $fontDir }}/Sora-Bold.ttf') format('truetype'); }
    @font-face { font-family: 'Sora'; font-weight: 600; src: url('{{ $fontDir }}/Sora-SemiBold.ttf') format('truetype'); }
    @page { margin: 20mm 20mm 28mm 20mm; }
    body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 9.5pt; color: #0C1E26; line-height: 1.4; }
    h1, h2, .sora { font-family: 'Sora', 'DejaVu Sans', sans-serif; }
    h1 { font-size: 20pt; color: #0B5E33; margin: 0; letter-spacing: .5pt; }
    .muted { color: #5E6B73; }
    .head td { vertical-align: top; }
    .box { background: #EEF2EF; padding: 10px 12px; border-radius: 6px; }
    table.items { width: 100%; border-collapse: collapse; margin-top: 18px; }
    table.items th { background: #0B5E33; color: #fff; font-weight: bold; font-size: 8.5pt; text-align: left; padding: 7px 6px; }
    table.items td { border-bottom: 1px solid #D5DDD8; padding: 7px 6px; vertical-align: top; }
    .r { text-align: right; white-space: nowrap; }
    table.totals { width: 46%; margin-left: 54%; border-collapse: collapse; margin-top: 10px; }
    table.totals td { padding: 5px 6px; }
    table.totals .grand td { background: #0C1E26; color: #fff; font-weight: bold; font-size: 11pt; }
    .footer { position: fixed; bottom: -18mm; left: 0; right: 0; border-top: 2px solid #1A8C44; padding-top: 6px; font-size: 7.5pt; color: #5E6B73; text-align: center; }
    .badge { display: inline-block; padding: 2px 8px; border-radius: 10px; background: #F2A007; color: #0C1E26; font-size: 8pt; font-weight: bold; }
    .kit { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 14px -6px 0; }
    .kit td { background: #EEF2EF; border-top: 3px solid #3DAE49; padding: 8px 10px; width: 25%; vertical-align: top; }
    .kit .v { font-family: 'Sora', 'DejaVu Sans', sans-serif; font-weight: 700; font-size: 13pt; color: #0B5E33; }
    .kit .l { font-size: 7.5pt; color: #5E6B73; text-transform: uppercase; letter-spacing: .5pt; }
    .kit .s { font-size: 7.5pt; color: #5E6B73; }
    h3 { font-family: 'Sora', 'DejaVu Sans', sans-serif; font-size: 10pt; margin: 18px 0 6px; color: #0B5E33; }
    table.plan { width: 100%; border-collapse: collapse; }
    table.plan td { padding: 5px 6px; border-bottom: 1px solid #D5DDD8; }
    .steps td { width: 25%; vertical-align: top; padding: 0 6px 0 0; font-size: 8pt; }
    .steps .n { display: inline-block; width: 16px; height: 16px; border-radius: 8px; background: #0B5E33; color: #fff; text-align: center; font-size: 8pt; font-weight: bold; }
    .sign td { width: 50%; vertical-align: top; padding-top: 6px; }
</style>
</head>
<body>
    <div class="footer">
        ELECINFO · {{ $company['address'] }}, {{ $company['city'] }}, RD Congo · {{ implode(' · ', $company['phones']) }} · {{ collect([$company['email'], $company['email_alt'] ?? null])->filter()->implode(' · ') }}<br>
        RCCM : {{ $company['rccm'] ?: __('à compléter') }} · Id. Nat. : {{ $company['id_nat'] ?: __('à compléter') }} · {{ __('N° impôt') }} : {{ $company['nif'] ?: __('à compléter') }}
    </div>

    <table class="head" width="100%">
        <tr>
            <td width="55%"><img src="{{ $logo }}" style="height: 54px;" alt="ELECINFO"></td>
            <td width="45%" style="text-align: right;">
                <h1>{{ __('DEVIS') }}</h1>
                <div class="sora" style="font-size: 11pt; font-weight: 600;">{{ $q->displayNumber() }}</div>
                <div class="muted">{{ __('Date') }} : {{ ($q->sent_at ?? $q->created_at)->format('d/m/Y') }}</div>
                @if ($q->valid_until)<div class="muted">{{ __('Valable jusqu\'au') }} : {{ $q->valid_until->format('d/m/Y') }}</div>@endif
                @if (! $q->number)<div style="margin-top: 4px;"><span class="badge">{{ __('BROUILLON, NON VALABLE') }}</span></div>@endif
            </td>
        </tr>
    </table>

    <table width="100%" style="margin-top: 18px;">
        <tr>
            <td width="50%" style="vertical-align: top; padding-right: 10px;">
                <div class="muted" style="font-size: 8pt; text-transform: uppercase; letter-spacing: 1px;">{{ __('Émetteur') }}</div>
                <strong>ELECINFO</strong><br>{{ $company['address'] }}<br>{{ $company['city'] }}, RD Congo<br>{{ implode(' · ', $company['phones']) }}<br>{{ collect([$company['email'], $company['email_alt'] ?? null])->filter()->implode(' · ') }}
                @if ($q->creator)<br>{{ __('Interlocuteur') }} : {{ $q->creator->name }}@endif
            </td>
            <td width="50%" style="vertical-align: top;">
                <div class="box">
                    <div class="muted" style="font-size: 8pt; text-transform: uppercase; letter-spacing: 1px;">{{ __('Client') }}</div>
                    <strong>{{ $q->client->legal_name ?: $q->client->name }}</strong><br>
                    @if ($q->client->address){{ $q->client->address }}<br>@endif
                    @if ($q->client->commune){{ $q->client->commune }}, @endif{{ $q->client->city }}<br>
                    @if ($q->client->phone){{ $q->client->phone }}<br>@endif
                    @if ($q->client->email){{ $q->client->email }}@endif
                    @if ($q->client->rccm)<br>RCCM : {{ $q->client->rccm }}@endif
                    @if ($q->client->nif) · NIF : {{ $q->client->nif }}@endif
                </div>
            </td>
        </tr>
    </table>

    <h2 style="font-size: 12pt; margin: 22px 0 0;">{{ $q->title }}</h2>
    @if ($q->quoteRequest)<div class="muted">{{ __('Suite à votre demande :ref', ['ref' => $q->quoteRequest->reference]) }}</div>@endif

    @if ($kit)
        {{-- Fiche technique du générateur photovoltaïque --}}
        <table class="kit">
            <tr>
                <td><div class="l">{{ __('Champ photovoltaïque') }}</div><div class="v">{{ num($kit['peak_kwc'], fmod($kit['peak_kwc'], 1) ? 1 : 0) }} kWc</div><div class="s">{{ __('Puissance crête des panneaux') }}</div></td>
                <td><div class="l">{{ __('Stockage') }}</div><div class="v">{{ num($kit['battery_kwh'], fmod($kit['battery_kwh'], 1) ? 1 : 0) }} kWh</div><div class="s">{{ __('Énergie disponible la nuit et pendant les coupures') }}</div></td>
                <td><div class="l">{{ __('Onduleur') }}</div><div class="v">{{ num($kit['inverter_kva'], fmod($kit['inverter_kva'], 1) ? 1 : 0) }} kVA</div><div class="s">{{ __('Puissance utilisable simultanément') }}</div></td>
                <td><div class="l">{{ __('Production estimée') }}</div><div class="v">≈ {{ num($kit['production_kwh'], 1) }} kWh/j</div><div class="s">@if ($kit['consumption_kwh']){{ __('Besoin calculé : :c kWh/j', ['c' => num((float) $kit['consumption_kwh'], 1)]) }}@else{{ __('Moyenne annuelle à Kinshasa') }}@endif</div></td>
            </tr>
        </table>
        <div class="s muted" style="font-size: 7.5pt; margin-top: 4px;">{{ __('Production indicative : :psh h d\'ensoleillement équivalent par jour et :loss % de pertes (câbles, température, poussière). Elle varie selon la saison, l\'orientation et l\'ombrage.', ['psh' => num((float) settings('solar.peak_sun_hours', 4.5), 1), 'loss' => num((float) settings('solar.losses', 0.25) * 100)]) }}</div>
    @endif

    <table class="items">
        <thead><tr><th width="4%">#</th><th>{{ __('Désignation') }}</th><th class="r" width="9%">{{ __('Qté') }}</th><th width="7%">{{ __('Unité') }}</th><th class="r" width="14%">{{ __('Prix unitaire') }}</th>@if ($hasDiscount)<th class="r" width="8%">{{ __('Remise') }}</th>@endif<th class="r" width="15%">{{ (float) $q->tax_rate > 0 ? __('Total HT') : __('Montant') }}</th></tr></thead>
        <tbody>
            @foreach ($q->items as $i => $it)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $it->description }}</td>
                    <td class="r">{{ num((float) $it->quantity, fmod((float) $it->quantity, 1) ? 2 : 0) }}</td>
                    <td>{{ $it->unit }}</td>
                    <td class="r">{{ money($it->unit_price, $q->currency) }}</td>
                    @if ($hasDiscount)<td class="r">{{ (float) $it->discount_pct ? num((float) $it->discount_pct, 0).' %' : '' }}</td>@endif
                    <td class="r">{{ money($it->line_total, $q->currency) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        @if ((float) $q->discount_total > 0)<tr><td>{{ __('Remises accordées') }}</td><td class="r">− {{ money($q->discount_total, $q->currency) }}</td></tr>@endif
        @if ((float) $q->tax_rate > 0)
            <tr><td>{{ __('Total HT') }}</td><td class="r">{{ money($q->subtotal, $q->currency) }}</td></tr>
            <tr><td>{{ __('TVA :rate %', ['rate' => num((float) $q->tax_rate, (float) $q->tax_rate == (int) $q->tax_rate ? 0 : 2)]) }}</td><td class="r">{{ money($q->tax_total, $q->currency) }}</td></tr>
            <tr class="grand"><td>{{ __('Total TTC') }}</td><td class="r">{{ money($q->total, $q->currency) }}</td></tr>
        @else
            <tr class="grand"><td>{{ __('Total') }}</td><td class="r">{{ money($q->total, $q->currency) }}</td></tr>
            <tr><td colspan="2" class="r muted">{{ __('TVA non applicable') }}</td></tr>
        @endif
    </table>

    @if ($schedule)
        <div style="page-break-inside: avoid;">
        <h3>{{ __('Échéancier de paiement') }}</h3>
        <table class="plan">
            @foreach ($schedule as $row)
                <tr><td>{{ $row['label'] }}</td><td class="r muted">{{ num($row['pct']) }} %</td><td class="r" style="font-weight: bold;">{{ money($row['amount'], $q->currency) }}</td></tr>
            @endforeach
        </table>
        </div>
    @endif

    @if ($kit)
        @php($w = (array) settings('warranties'))
        <div style="page-break-inside: avoid;">
        <h3>{{ __('Garanties') }}</h3>
        <table class="plan">
            @foreach (['panels' => __('Panneaux photovoltaïques'), 'inverter' => __('Onduleur'), 'batteries' => __('Batteries'), 'workmanship' => __('Installation (main-d\'œuvre)')] as $k => $label)
                <tr><td>{{ $label }}</td><td class="r">{{ ($w[$k] ?? null) ?: __('Selon le fabricant (fiche technique remise)') }}</td></tr>
            @endforeach
        </table>
        </div>

        <div style="page-break-inside: avoid;">
        <h3>{{ __('Déroulement') }}</h3>
        <table class="steps" width="100%"><tr>
            <td><span class="n">1</span> <strong>{{ __('Commande') }}</strong><br><span class="muted">{{ __('Signature du devis et acompte ; commande du matériel.') }}</span></td>
            <td><span class="n">2</span> <strong>{{ __('Installation') }}</strong><br><span class="muted">{{ __('Pose des panneaux, câblage, protections AC/DC et mise à la terre.') }}</span></td>
            <td><span class="n">3</span> <strong>{{ __('Mise en service') }}</strong><br><span class="muted">{{ __('Essais, réglages de l\'onduleur et formation à l\'utilisation.') }}</span></td>
            <td><span class="n">4</span> <strong>{{ __('Suivi') }}</strong><br><span class="muted">{{ __('Rapport remis, garanties enregistrées, entretien conseillé tous les 6 mois.') }}</span></td>
        </tr></table>
        </div>
    @endif

    @php($pay = (array) settings('payment'))
    @if (! empty($pay['bank']) || ! empty($pay['mobile_money']))
        <div style="page-break-inside: avoid;">
        <h3>{{ __('Modalités de règlement') }}</h3>
        <table class="plan">
            @if (! empty($pay['bank']))<tr><td width="28%"><strong>{{ __('Virement bancaire') }}</strong></td><td>{!! nl2br(e($pay['bank'])) !!}</td></tr>@endif
            @if (! empty($pay['mobile_money']))<tr><td width="28%"><strong>{{ __('Mobile money') }}</strong></td><td>{!! nl2br(e($pay['mobile_money'])) !!}</td></tr>@endif
            <tr><td colspan="2" class="muted">{{ __('Indiquez la référence :num avec votre paiement. Un reçu vous est remis pour chaque règlement.', ['num' => $q->displayNumber()]) }}</td></tr>
        </table>
        </div>
    @endif

    @if ($q->notes)<div style="margin-top: 18px;"><strong>{{ __('Remarques') }}</strong><br>{!! nl2br(e($q->notes)) !!}</div>@endif
    <div style="margin-top: 14px;" class="muted"><strong style="color:#0C1E26">{{ __('Conditions') }}</strong><br>{!! nl2br(e($q->terms ?: settings('quote_terms'))) !!}</div>

    <table class="sign" width="100%" style="margin-top: 24px;">
        <tr>
            <td><strong>{{ __('Pour ELECINFO') }}</strong><br><span class="muted">{{ $q->approver?->name ?? $q->creator?->name }}</span></td>
            <td>
                <strong>{{ __('Bon pour accord du client') }}</strong><br>
                @if ($q->status === 'accepted' || $q->status === 'converted')
                    <span style="color:#0B5E33;">{{ __('Accepté en ligne le :date par :name', ['date' => $q->responded_at?->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i'), 'name' => $q->response_name]) }}</span>
                @else
                    <span class="muted">{{ __('Date, nom et signature, ou acceptation en ligne') }}</span>
                @endif
            </td>
        </tr>
    </table>
</body>
</html>
