@php
    $th = 'text-align:left;font-size:.8rem;opacity:.7;padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.25)';
    $td = 'padding:.45rem .5rem;border-bottom:1px solid rgba(127,127,127,.12)';
    $best = 'color:#15803d;font-weight:700';
@endphp
@if (count($rows) < 2)
    <p style="opacity:.7;font-size:.9rem">Ajoutez au moins deux offres (onglet « Offres reçues ») pour les comparer.</p>
@endif
@if ($rows)
    <table style="width:100%;border-collapse:collapse;font-size:.9rem">
        <thead><tr><th style="{{ $th }}">Fournisseur</th><th style="{{ $th }};text-align:right">Prix</th><th style="{{ $th }};text-align:right">Équivalent USD</th><th style="{{ $th }};text-align:right">Délai</th><th style="{{ $th }};text-align:right">Garantie</th><th style="{{ $th }};text-align:right">Note fournisseur</th><th style="{{ $th }}">Validité</th></tr></thead>
        <tbody>
            @foreach ($rows as $r)
                @php $o = $r['offer']; @endphp
                <tr style="{{ $selected === $o->id ? 'background:rgba(21,128,61,.08)' : '' }}">
                    <td style="{{ $td }}">{{ $o->supplier->name }} @if ($selected === $o->id)<strong style="color:#15803d"> · retenue</strong>@endif</td>
                    <td style="{{ $td }};text-align:right;white-space:nowrap">{{ money((float) $o->amount, $o->currency, 'fr') }}</td>
                    <td style="{{ $td }};text-align:right;white-space:nowrap;{{ $r['best_price'] ? $best : '' }}">{{ $r['amount_usd'] === null ? 'Taux CDF manquant' : money($r['amount_usd'], 'USD', 'fr') }}</td>
                    <td style="{{ $td }};text-align:right;{{ $r['fastest'] ? $best : '' }}">{{ $o->lead_time_days === null ? '—' : $o->lead_time_days.' j' }}</td>
                    <td style="{{ $td }};text-align:right;{{ $r['best_warranty'] ? $best : '' }}">{{ $o->warranty_months === null ? '—' : $o->warranty_months.' mois' }}</td>
                    <td style="{{ $td }};text-align:right">{{ $r['rating'] === null ? '—' : num($r['rating'], 1, 'fr').' / 5' }}</td>
                    <td style="{{ $td }};{{ $r['expired'] ? 'color:#dc2626' : '' }}">{{ $o->valid_until?->format('d/m/Y') ?? '—' }}{{ $r['expired'] ? ' (expirée)' : '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p style="font-size:.75rem;opacity:.7;margin-top:.5rem">En vert : meilleur prix (converti en USD au taux du jour), délai le plus court, garantie la plus longue.</p>
@endif
