<x-filament-panels::page>
    @php
        $d = $this->getData();
        $f = $d['filters'];
        $card = 'background:var(--color-white,#fff);border:1px solid rgba(127,127,127,.2);border-radius:12px;padding:1rem 1.25rem';
        $tile = 'border:1px solid rgba(127,127,127,.2);border-radius:10px;padding:.6rem .8rem;min-width:150px;flex:1';
        $th = 'text-align:left;font-size:.8rem;opacity:.7;padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.25)';
        $td = 'padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.12)';
        $tdr = $td.';text-align:right;white-space:nowrap';
        $input = 'border:1px solid rgba(127,127,127,.35);border-radius:8px;padding:.35rem .5rem;background:transparent';
        $m = fn ($v, $c) => money($v, $c, 'fr');
        $pct = fn ($v) => $v === null ? '—' : num($v, 1, 'fr').' %';
        $trend = fn ($v, $label) => $v === null ? '' : '<span style="font-size:.75rem;color:'.($v >= 0 ? '#1A8C44' : '#D9534F').'">'.($v >= 0 ? '+' : '').num($v, 1, 'fr').' % '.e($label).'</span>';
        $charts = $d['charts'];
        $chart = fn (string $k) => isset($charts[$k]) ? $k : null;
        $dom = fn ($k) => $k === 'none' ? 'Non renseigné' : (config("elecinfo.domains.$k.fr") ?? $k);
    @endphp

    <form wire:submit.prevent="$refresh" style="{{ $card }};display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end" class="dark:bg-gray-900">
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Du <input type="date" wire:model.live="from" style="{{ $input }}"></label>
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Au <input type="date" wire:model.live="to" style="{{ $input }}"></label>
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Domaine
            <select wire:model.live="domain" style="{{ $input }}"><option value="">Tous</option>@foreach (config('elecinfo.domains') as $k => $dm)<option value="{{ $k }}">{{ $dm['fr'] }}</option>@endforeach</select>
        </label>
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Devise
            <select wire:model.live="currency" style="{{ $input }}"><option value="">Toutes</option><option>USD</option><option>CDF</option></select>
        </label>
        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
            @foreach (['month' => 'Ce mois', 'last_month' => 'Mois dernier', 'year' => 'Cette année', '12m' => '12 derniers mois', 'last_year' => 'Année dernière'] as $k => $l)
                <x-filament::button size="xs" color="gray" wire:click="preset('{{ $k }}')">{{ $l }}</x-filament::button>
            @endforeach
        </div>
        <x-filament::button size="sm" icon="heroicon-o-document-arrow-down" wire:click="export('all', 'pdf')">Tout en PDF</x-filament::button>
        <span style="font-size:.75rem;opacity:.7;flex-basis:100%">Comparaisons : période précédente de même durée et même période de l'année précédente. Les montants ne sont jamais convertis d'une devise à l'autre. Méthodes de calcul : voir la documentation « Tableau de bord direction ».</span>
    </form>

    @foreach ($this->sections() as $s)
        @php $v = $d[$s]; @endphp
        <section style="{{ $card }}" class="dark:bg-gray-900" id="bi-{{ $s }}">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.75rem;gap:.5rem;flex-wrap:wrap">
                <h2 style="font-weight:600">{{ \App\Filament\Pages\BiDashboard::SECTIONS[$s][0] }}</h2>
                <div style="display:flex;gap:.35rem">
                    <x-filament::button size="xs" color="gray" icon="heroicon-o-table-cells" wire:click="export('{{ $s }}', 'xlsx')">Excel</x-filament::button>
                    <x-filament::button size="xs" color="gray" icon="heroicon-o-document-arrow-down" wire:click="export('{{ $s }}', 'pdf')">PDF</x-filament::button>
                </div>
            </div>

            @switch($s)
                @case('revenue')
                    @forelse ($v as $cur => $r)
                        <div style="display:flex;flex-wrap:wrap;gap:.6rem;margin-bottom:.75rem">
                            <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">CA HT ({{ $cur }})</div><div style="font-size:1.3rem;font-weight:700">{{ $m($r['ht'], $cur) }}</div>{!! $trend($r['trend_previous'], 'vs période préc.') !!}<br>{!! $trend($r['trend_last_year'], 'vs N-1') !!}</div>
                            <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">CA TTC</div><div style="font-size:1.1rem;font-weight:600">{{ $m($r['ttc'], $cur) }}</div><div style="font-size:.75rem;opacity:.7">{{ $r['count'] }} facture(s)</div></div>
                            <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Par domaine (HT)</div>@foreach (array_slice($r['domains'], 0, 5, true) as $k => $amt)<div style="font-size:.8rem;display:flex;justify-content:space-between;gap:.5rem"><span>{{ $dom($k) }}</span><span>{{ $m($amt, $cur) }}</span></div>@endforeach</div>
                        </div>
                        @if ($chart('revenue_'.$cur)) @livewire(\App\Filament\Widgets\BiChart::class, ['title' => $charts['revenue_'.$cur]['title'], 'chartType' => 'bar', 'chart' => $charts['revenue_'.$cur]['data'], 'legend' => false], key('revenue_'.$cur.md5(json_encode($charts['revenue_'.$cur])))) @endif
                    @empty <p style="opacity:.7">Aucune facture émise sur la période.</p> @endforelse
                    @break

                @case('crm')
                    <div style="display:flex;flex-wrap:wrap;gap:.6rem">
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Clients</div><div style="font-size:1.3rem;font-weight:700">{{ $v['clients'] }}</div></div>
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Prospects</div><div style="font-size:1.3rem;font-weight:700">{{ $v['prospects'] }}</div></div>
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Nouveaux comptes sur la période</div><div style="font-size:1.3rem;font-weight:700">{{ $v['new'] }}</div><span style="font-size:.75rem;opacity:.7">dont {{ $v['new_prospects'] }} prospect(s)</span> {!! $trend($v['trend_previous'], 'vs période préc.') !!}</div>
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Inactifs</div><div style="font-size:1.3rem;font-weight:700">{{ $v['inactive'] }}</div></div>
                    </div>
                    @break

                @case('conversion')
                    <div style="display:flex;flex-wrap:wrap;gap:.6rem;margin-bottom:.75rem">
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Demandes → devis</div><div style="font-size:1.3rem;font-weight:700">{{ $pct($v['rate_quoted']) }}</div></div>
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Devis → commandes</div><div style="font-size:1.3rem;font-weight:700">{{ $pct($v['rate_won']) }}</div></div>
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Conversion globale</div><div style="font-size:1.3rem;font-weight:700">{{ $pct($v['rate_overall']) }}</div></div>
                    </div>
                    <p style="font-size:.75rem;opacity:.7;margin-bottom:.5rem">Cohorte des demandes de devis reçues sur la période (hors annulées) : part ayant reçu au moins un devis envoyé, puis part dont un devis a été accepté.</p>
                    @livewire(\App\Filament\Widgets\BiChart::class, ['title' => $charts['conversion']['title'], 'chartType' => 'bar', 'chart' => $charts['conversion']['data'], 'legend' => false, 'integers' => true], key('conv'.md5(json_encode($charts['conversion']))))
                    @break

                @case('projects')
                    <div style="display:flex;flex-wrap:wrap;gap:.6rem;margin-bottom:.75rem">
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Projets en cours</div><div style="font-size:1.3rem;font-weight:700">{{ $v['active'] }}</div></div>
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Avancement physique moyen</div><div style="font-size:1.3rem;font-weight:700">{{ $pct($v['avg_physical']) }}</div></div>
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">En retard</div><div style="font-size:1.3rem;font-weight:700">{{ $v['late'] }}</div></div>
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Par statut</div>@foreach ($v['by_status'] as $k => $n)<div style="font-size:.8rem;display:flex;justify-content:space-between"><span>{{ \App\Models\Project::STATUSES[$k] }}</span><span>{{ $n }}</span></div>@endforeach</div>
                    </div>
                    @if ($v['rows'])
                        <table style="width:100%;border-collapse:collapse"><thead><tr><th style="{{ $th }}">Projet</th><th style="{{ $th }}">Client</th><th style="{{ $th }}">Fin prévue</th><th style="{{ $th }};text-align:right">Physique</th><th style="{{ $th }};text-align:right">Financier</th></tr></thead>
                        <tbody>@foreach ($v['rows'] as $r)<tr><td style="{{ $td }}">{{ $r['code'] }} · {{ $r['title'] }}</td><td style="{{ $td }}">{{ $r['client'] }}</td><td style="{{ $td }}{{ $r['late'] ? ';color:#D9534F;font-weight:600' : '' }}">{{ $r['end'] ? \Illuminate\Support\Carbon::parse($r['end'])->format('d/m/Y') : '—' }}</td><td style="{{ $tdr }}">{{ $pct($r['physical']) }}</td><td style="{{ $tdr }}">{{ $pct($r['financial']) }}</td></tr>@endforeach</tbody></table>
                    @endif
                    @break

                @case('profitability')
                    @if ($v['sectors'])
                        <table style="width:100%;border-collapse:collapse;margin-bottom:.75rem"><thead><tr><th style="{{ $th }}">Secteur</th><th style="{{ $th }};text-align:right">Projets</th><th style="{{ $th }};text-align:right">Recettes HT</th><th style="{{ $th }};text-align:right">Coûts réels</th><th style="{{ $th }};text-align:right">Marge</th><th style="{{ $th }};text-align:right">Marge %</th></tr></thead>
                        <tbody>@foreach ($v['sectors'] as $r)<tr><td style="{{ $td }}">{{ \App\Models\Project::TYPES[$r['type']] ?? $r['type'] }} ({{ $r['currency'] }})</td><td style="{{ $tdr }}">{{ $r['projects'] }}</td><td style="{{ $tdr }}">{{ $m($r['revenue'], $r['currency']) }}</td><td style="{{ $tdr }}">{{ $m($r['costs'], $r['currency']) }}</td><td style="{{ $tdr }};font-weight:600;color:{{ $r['margin'] < 0 ? '#D9534F' : 'inherit' }}">{{ $m($r['margin'], $r['currency']) }}</td><td style="{{ $tdr }}">{{ $pct($r['margin_pct']) }}</td></tr>@endforeach</tbody></table>
                        <details><summary style="cursor:pointer;font-size:.85rem">Détail par projet ({{ count($v['projects']) }})</summary>
                            <table style="width:100%;border-collapse:collapse;margin-top:.5rem"><tbody>@foreach ($v['projects'] as $r)<tr><td style="{{ $td }}">{{ $r['code'] }} · {{ $r['name'] }}</td><td style="{{ $tdr }}">{{ $m($r['revenue'], $r['currency']) }}</td><td style="{{ $tdr }}">{{ $m($r['costs'], $r['currency']) }}</td><td style="{{ $tdr }};font-weight:600">{{ $m($r['margin'], $r['currency']) }}</td><td style="{{ $tdr }}">{{ $pct($r['margin_pct']) }}</td></tr>@endforeach</tbody></table>
                        </details>
                    @else <p style="opacity:.7">Aucun projet.</p> @endif
                    @break

                @case('receivables')
                    @forelse ($v['totals'] as $cur => $t)
                        <div style="display:flex;flex-wrap:wrap;gap:.6rem;margin-bottom:.5rem">
                            <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Créances au {{ \Illuminate\Support\Carbon::parse($f['to'])->format('d/m/Y') }} ({{ $cur }})</div><div style="font-size:1.3rem;font-weight:700">{{ $m($t['total'], $cur) }}</div></div>
                            <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Dont plus de 90 jours</div><div style="font-size:1.3rem;font-weight:700;color:{{ $t['90+'] > 0 ? '#D9534F' : 'inherit' }}">{{ $m($t['90+'], $cur) }}</div></div>
                        </div>
                        @livewire(\App\Filament\Widgets\BiChart::class, ['title' => $charts['receivables_'.$cur]['title'], 'chartType' => 'bar', 'chart' => $charts['receivables_'.$cur]['data'], 'legend' => false], key('rec_'.$cur.md5(json_encode($charts['receivables_'.$cur]))))
                    @empty <p style="opacity:.7">Aucune créance ouverte.</p> @endforelse
                    @break

                @case('stock')
                    <div style="display:flex;flex-wrap:wrap;gap:.6rem;margin-bottom:.75rem">
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Valeur au CMP au {{ \Illuminate\Support\Carbon::parse($f['to'])->format('d/m/Y') }}</div><div style="font-size:1.3rem;font-weight:700">{{ $m($v['total_usd'], 'USD') }}</div>@if ($v['total_cdf'] !== null)<div style="font-size:.75rem;opacity:.7">≈ {{ $m($v['total_cdf'], 'CDF') }}</div>@endif</div>
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Articles en stock</div><div style="font-size:1.3rem;font-weight:700">{{ $v['items'] }}</div></div>
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Articles sous le seuil (aujourd'hui)</div><div style="font-size:1.3rem;font-weight:700;color:{{ count($v['low']) ? '#D9534F' : 'inherit' }}">{{ count($v['low']) }}</div></div>
                    </div>
                    @if ($v['low'])
                        <table style="width:100%;border-collapse:collapse"><thead><tr><th style="{{ $th }}">Article</th><th style="{{ $th }};text-align:right">Disponible</th><th style="{{ $th }};text-align:right">Seuil</th></tr></thead>
                        <tbody>@foreach ($v['low'] as $r)<tr><td style="{{ $td }}">{{ $r['sku'] }} · {{ $r['name'] }}</td><td style="{{ $tdr }}">{{ num($r['available'], 2, 'fr') }} {{ $r['unit'] }}</td><td style="{{ $tdr }}">{{ num($r['min'], 2, 'fr') }}</td></tr>@endforeach</tbody></table>
                    @endif
                    @break

                @case('interventions')
                    <div style="display:flex;flex-wrap:wrap;gap:.6rem;margin-bottom:.75rem">
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Ouvertes / résolues</div><div style="font-size:1.3rem;font-weight:700">{{ $v['opened'] }} / {{ $v['resolved'] }}</div><span style="font-size:.75rem;opacity:.7">{{ $v['backlog'] }} en cours</span></div>
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Délai moyen de résolution</div><div style="font-size:1.3rem;font-weight:700">{{ $v['avg_hours'] === null ? '—' : num($v['avg_hours'], 1, 'fr').' h' }}</div>@if ($v['avg_hours_previous'] !== null)<span style="font-size:.75rem;opacity:.7">période préc. : {{ num($v['avg_hours_previous'], 1, 'fr') }} h</span>@endif</div>
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Respect du délai cible</div><div style="font-size:1.3rem;font-weight:700">{{ $pct($v['sla']) }}</div></div>
                    </div>
                    @livewire(\App\Filament\Widgets\BiChart::class, ['title' => $charts['interventions']['title'], 'chartType' => 'line', 'chart' => $charts['interventions']['data'], 'legend' => true, 'integers' => true], key('int'.md5(json_encode($charts['interventions']))))
                    @break

                @case('teams')
                    @if ($v)
                        <table style="width:100%;border-collapse:collapse"><thead><tr><th style="{{ $th }}">Technicien</th><th style="{{ $th }};text-align:right">Résolues</th><th style="{{ $th }};text-align:right">Délai moyen</th><th style="{{ $th }};text-align:right">Délai cible respecté</th><th style="{{ $th }};text-align:right">Note moyenne</th></tr></thead>
                        <tbody>@foreach ($v as $r)<tr><td style="{{ $td }}">{{ $r['name'] }}</td><td style="{{ $tdr }}">{{ $r['resolved'] }}</td><td style="{{ $tdr }}">{{ num($r['avg_hours'], 1, 'fr') }} h</td><td style="{{ $tdr }}">{{ $pct($r['sla']) }}</td><td style="{{ $tdr }}">{{ $r['rating'] === null ? '—' : num($r['rating'], 2, 'fr').' / 5' }}</td></tr>@endforeach</tbody></table>
                        <p style="font-size:.75rem;opacity:.7;margin-top:.5rem">Une intervention réalisée à plusieurs compte pour chaque technicien affecté.</p>
                    @else <p style="opacity:.7">Aucune intervention résolue sur la période.</p> @endif
                    @break

                @case('satisfaction')
                    <div style="display:flex;flex-wrap:wrap;gap:.6rem;margin-bottom:.75rem">
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Note moyenne des interventions</div><div style="font-size:1.3rem;font-weight:700">{{ $v['average'] === null ? '—' : num($v['average'], 2, 'fr').' / 5' }}</div><span style="font-size:.75rem;opacity:.7">{{ $v['count'] }} évaluation(s)@if ($v['delta'] !== null) · {{ $v['delta'] >= 0 ? '+' : '' }}{{ num($v['delta'], 2, 'fr') }} vs période préc.@endif</span></div>
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Répartition</div>@foreach (array_reverse($v['distribution'], true) as $k => $n)<div style="font-size:.8rem;display:flex;justify-content:space-between"><span>{{ $k }} / 5</span><span>{{ $n }}</span></div>@endforeach</div>
                        <div style="{{ $tile }}"><div style="font-size:.75rem;opacity:.7">Avis boutique publiés (toutes périodes)</div><div style="font-size:1.3rem;font-weight:700">{{ $v['shop_reviews'] === null ? '—' : num($v['shop_reviews'], 2, 'fr').' / 5' }}</div></div>
                    </div>
                    <p style="font-size:.75rem;opacity:.7;margin-bottom:.5rem">Évaluations laissées par les clients dans leur espace, après une intervention résolue ou clôturée.</p>
                    @if ($v['count']) @livewire(\App\Filament\Widgets\BiChart::class, ['title' => $charts['satisfaction']['title'], 'chartType' => 'line', 'chart' => $charts['satisfaction']['data'], 'legend' => false], key('sat'.md5(json_encode($charts['satisfaction'])))) @endif
                    @break
            @endswitch
        </section>
    @endforeach
</x-filament-panels::page>
