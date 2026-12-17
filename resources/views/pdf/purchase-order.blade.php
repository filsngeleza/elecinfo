<!DOCTYPE html>
<html lang="fr">
<head><meta charset="utf-8">@include('pdf._finance-style')</head>
<body>
    <div class="footer">
        ELECINFO · {{ $company['address'] }}, {{ $company['city'] }}, RD Congo · {{ implode(' · ', $company['phones']) }} · {{ $company['email'] }}<br>
        RCCM : {{ $company['rccm'] ?: 'à compléter' }} · Id. Nat. : {{ $company['id_nat'] ?: 'à compléter' }} · N° impôt : {{ $company['nif'] ?: 'à compléter' }}
    </div>
    <table class="head" width="100%">
        <tr>
            <td width="55%"><img src="{{ $logo }}" style="height: 54px;" alt="ELECINFO"></td>
            <td width="45%" style="text-align: right;">
                <h1>BON DE COMMANDE</h1>
                <div class="sora" style="font-size: 11pt; font-weight: 600;">{{ $po->number ?? 'Brouillon' }}</div>
                <div class="muted">Date : {{ ($po->issued_at ?? $po->created_at)->timezone(config('elecinfo.timezone'))->format('d/m/Y') }}</div>
                @if ($po->status === 'draft')<div style="margin-top: 4px;"><span class="badge">BROUILLON, NON VALABLE</span></div>@endif
            </td>
        </tr>
    </table>

    <table width="100%" style="margin-top: 18px;">
        <tr>
            <td width="50%" style="vertical-align: top; padding-right: 10px;">
                <div class="cap">Acheteur</div>
                <strong>ELECINFO</strong><br>{{ $company['address'] }}<br>{{ $company['city'] }}, RD Congo<br>{{ implode(' · ', $company['phones']) }}<br>{{ $company['email'] }}
            </td>
            <td width="50%" style="vertical-align: top;">
                <div class="box">
                    <div class="cap">Fournisseur</div>
                    <strong>{{ $po->supplier->name }}</strong><br>
                    @if ($po->supplier->contact_name){{ $po->supplier->contact_name }}<br>@endif
                    @if ($po->supplier->address){{ $po->supplier->address }}<br>@endif
                    @if ($po->supplier->country){{ $po->supplier->country }}<br>@endif
                    {{ collect([$po->supplier->phone, $po->supplier->email])->filter()->implode(' · ') }}
                </div>
            </td>
        </tr>
    </table>

    <table class="plan" style="margin-top: 16px;">
        <tr><td width="30%" class="muted">Livraison souhaitée</td><td>{{ $po->expected_on?->format('d/m/Y') ?? 'À convenir' }}</td></tr>
        <tr><td class="muted">Lieu de livraison</td><td>{{ $po->delivery_address ?: $company['address'].', '.$company['city'] }}</td></tr>
        @if ($po->project)<tr><td class="muted">Projet</td><td>{{ $po->project->code }}</td></tr>@endif
        @if ($po->supplier->payment_terms)<tr><td class="muted">Conditions de paiement</td><td>{{ $po->supplier->payment_terms }}</td></tr>@endif
    </table>

    <table class="items">
        <thead><tr><th width="5%">#</th><th>Désignation</th><th class="r" width="10%">Qté</th><th width="8%">Unité</th><th class="r" width="17%">Prix unitaire</th><th class="r" width="17%">Montant</th></tr></thead>
        <tbody>
            @foreach ($po->items as $i => $it)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $it->description }}</td>
                    <td class="r">{{ num((float) $it->quantity, fmod((float) $it->quantity, 1) ? 2 : 0, 'fr') }}</td>
                    <td>{{ $it->unit }}</td>
                    <td class="r">{{ money((float) $it->unit_price, $po->currency, 'fr') }}</td>
                    <td class="r">{{ money(round((float) $it->quantity * (float) $it->unit_price, 2), $po->currency, 'fr') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <table class="totals">
        <tr class="grand"><td>Total</td><td class="r">{{ money((float) $po->total, $po->currency, 'fr') }}</td></tr>
    </table>

    @if ($po->notes)<div style="margin-top: 18px;"><strong>Remarques</strong><br>{!! nl2br(e($po->notes)) !!}</div>@endif
    <p class="muted" style="margin-top: 14px; font-size: 8pt;">Merci de rappeler le numéro de ce bon de commande sur votre bon de livraison et votre facture. Toute livraison est contrôlée à la réception ; les articles non conformes sont refusés.</p>

    <table class="sign" width="100%" style="margin-top: 24px;">
        <tr>
            <td><strong>Pour ELECINFO</strong><br><span class="muted">{{ $po->creator?->name }}</span><br><span class="muted">Nom, signature et cachet</span></td>
            <td><strong>Accusé de réception du fournisseur</strong><br><span class="muted">Date, nom et signature</span></td>
        </tr>
    </table>
</body>
</html>
