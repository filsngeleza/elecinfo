<x-filament-panels::page>
    @php
        $d = $this->getData();
        $th = 'text-align:left;font-size:.8rem;opacity:.7;padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.25)';
        $td = 'padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.12)';
        $tdr = $td.';text-align:right;white-space:nowrap';
    @endphp
    <p style="font-size:.85rem;opacity:.8">Prévision du mois prochain = moyenne entre la consommation mensuelle moyenne des 12 derniers mois et celle des 3 derniers mois (sorties projet, intervention et vente). Calculée uniquement pour les articles qui ont au moins {{ config('ai.forecast.min_months') }} mois d'historique. C'est une estimation : la décision d'achat reste humaine.</p>
    @if ($d['insufficient'])<p style="font-size:.85rem">{{ $d['insufficient'] }} article(s) actif(s) sans historique suffisant : pas de prévision.</p>@endif
    @if ($d['rows'])
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Article</th><th style="{{ $th }};text-align:right">Moy. 12 mois</th><th style="{{ $th }};text-align:right">Moy. 3 mois</th><th style="{{ $th }};text-align:right">Prévision mois prochain</th><th style="{{ $th }};text-align:right">Disponible</th><th style="{{ $th }};text-align:right">Couverture</th></tr></thead>
            <tbody>@foreach ($d['rows'] as $r)
                <tr><td style="{{ $td }}">{{ $r['item']->sku }} · {{ $r['item']->name }}</td><td style="{{ $tdr }}">{{ num($r['avg12'], 2, 'fr') }}</td><td style="{{ $tdr }}">{{ num($r['avg3'], 2, 'fr') }}</td>
                    <td style="{{ $tdr }};font-weight:600">{{ num($r['forecast'], 2, 'fr') }} {{ $r['item']->unit }}</td><td style="{{ $tdr }}">{{ num($r['available'], 2, 'fr') }}</td>
                    <td style="{{ $tdr }};color:{{ $r['coverage'] !== null && $r['coverage'] < 1 ? '#D9534F' : 'inherit' }}">{{ $r['coverage'] === null ? '—' : num($r['coverage'], 1, 'fr').' mois' }}</td></tr>
            @endforeach</tbody>
        </table>
    @else
        <p style="opacity:.7">Aucun article n'a encore {{ config('ai.forecast.min_months') }} mois d'historique : la prévision s'activera automatiquement ensuite.</p>
    @endif
</x-filament-panels::page>
