<x-filament-panels::page>
    @php
        $card = 'background:var(--color-white,#fff);border:1px solid rgba(127,127,127,.2);border-radius:12px;padding:1rem 1.25rem';
        $input = 'border:1px solid rgba(127,127,127,.35);border-radius:8px;padding:.35rem .5rem;background:transparent';
        $th = 'text-align:left;font-size:.8rem;opacity:.7;padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.25)';
        $td = 'padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.12)';
        $tdr = $td.';text-align:right;white-space:nowrap';
        $r = $this->report();
        $h = fn ($v) => $v === null ? '—' : num($v, 1, 'fr');
    @endphp
    <div style="{{ $card }};display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end" class="dark:bg-gray-900">
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Client
            <select wire:model.live="client" style="{{ $input }}"><option value="">Choisir un client</option>@foreach ($this->clients() as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
        </label>
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Période
            <select wire:model.live="months" style="{{ $input }}">@foreach ([1 => '1 mois', 3 => '3 mois', 6 => '6 mois', 12 => '12 mois', 24 => '24 mois'] as $m => $l)<option value="{{ $m }}">{{ $l }}</option>@endforeach</select>
        </label>
        @if ($r)<x-filament::button size="sm" color="gray" icon="heroicon-o-table-cells" wire:click="export">Exporter (Excel)</x-filament::button>@endif
    </div>

    @if ($r)
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem">
            <div style="{{ $card }}" class="dark:bg-gray-900"><p style="font-size:.85rem;opacity:.75">Interventions sous SLA</p><p style="font-size:1.6rem;font-weight:700">{{ $r['sla']['tickets'] }}</p></div>
            <div style="{{ $card }}" class="dark:bg-gray-900"><p style="font-size:.85rem;opacity:.75">SLA dépassés</p><p style="font-size:1.6rem;font-weight:700;color:{{ $r['sla']['breached'] ? '#dc2626' : 'inherit' }}">{{ $r['sla']['breached'] }}</p></div>
            <div style="{{ $card }}" class="dark:bg-gray-900"><p style="font-size:.85rem;opacity:.75">Respect des SLA</p><p style="font-size:1.6rem;font-weight:700">{{ $r['sla']['compliance'] === null ? '—' : num($r['sla']['compliance'], 1, 'fr').' %' }}</p></div>
            <div style="{{ $card }}" class="dark:bg-gray-900"><p style="font-size:.85rem;opacity:.75">Délai moyen d'arrivée</p><p style="font-size:1.6rem;font-weight:700">{{ $h($r['sla']['avg_response_hours']) }} h</p></div>
        </div>
        <section style="{{ $card }}" class="dark:bg-gray-900">
            <h2 style="font-weight:600;margin-bottom:.5rem">{{ $r['client']->name }} · du {{ $r['from']->format('d/m/Y') }} au {{ $r['to']->format('d/m/Y') }}</h2>
            <table style="width:100%;border-collapse:collapse;font-size:.9rem">
                <thead><tr><th style="{{ $th }}">Équipement</th><th style="{{ $th }};text-align:right">Disponibilité</th><th style="{{ $th }};text-align:right">Indisponibilité</th><th style="{{ $th }};text-align:right">Pannes</th><th style="{{ $th }};text-align:right">MTBF</th><th style="{{ $th }};text-align:right">MTTR</th></tr></thead>
                <tbody>
                    @forelse ($r['rows'] as $row)
                        <tr>
                            <td style="{{ $td }}"><a href="{{ \App\Filament\Resources\EquipmentResource::getUrl('view', ['record' => $row['equipment']]) }}" style="text-decoration:underline">{{ $row['equipment']->code }}</a> {{ $row['equipment']->name }}<br><span style="opacity:.7;font-size:.8rem">{{ $row['equipment']->site?->name }}</span></td>
                            <td style="{{ $tdr }};font-weight:600">{{ $row['availability'] === null ? '—' : num($row['availability'], 2, 'fr').' %' }}</td>
                            <td style="{{ $tdr }}">{{ $h($row['downtime']) }} h</td>
                            <td style="{{ $tdr }}">{{ $row['failures'] }}</td>
                            <td style="{{ $tdr }}">{{ $row['mtbf'] === null ? '—' : $h($row['mtbf']).' h' }}</td>
                            <td style="{{ $tdr }}">{{ $row['mttr'] === null ? '—' : $h($row['mttr']).' h' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" style="{{ $td }};opacity:.7">Aucun équipement enregistré pour ce client.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <p style="font-size:.75rem;opacity:.7;margin-top:.75rem">Disponibilité = (temps observé − indisponibilité) / temps observé. MTBF = (temps observé − indisponibilité) / nombre de pannes. MTTR = durée moyenne de réparation des pannes réparées. Détail des formules : docs/maintenance.md.</p>
        </section>
    @else
        <div style="{{ $card }}" class="dark:bg-gray-900"><p style="opacity:.7">Choisissez un client pour afficher son rapport.</p></div>
    @endif
</x-filament-panels::page>
