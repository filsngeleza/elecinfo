<x-filament-panels::page>
    @php
        $d = $this->getData();
        $card = 'background:var(--color-white,#fff);border:1px solid rgba(127,127,127,.2);border-radius:12px;padding:1rem 1.25rem';
        $th = 'text-align:left;font-size:.8rem;opacity:.7;padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.25)';
        $td = 'padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.12)';
        $tdr = $td.';text-align:right;white-space:nowrap';
        $input = 'border:1px solid rgba(127,127,127,.35);border-radius:8px;padding:.35rem .5rem;background:transparent';
        $m = fn ($v, $c) => money($v, $c, 'fr');
    @endphp

    <form wire:submit.prevent="$refresh" style="{{ $card }};display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end" class="dark:bg-gray-900">
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Du <input type="date" wire:model.live="from" style="{{ $input }}"></label>
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Au <input type="date" wire:model.live="to" style="{{ $input }}"></label>
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Domaine
            <select wire:model.live="domain" style="{{ $input }}"><option value="">Tous</option>@foreach (config('elecinfo.domains') as $k => $dom)<option value="{{ $k }}">{{ $dom['fr'] }}</option>@endforeach</select>
        </label>
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Devise
            <select wire:model.live="currency" style="{{ $input }}"><option value="">Toutes</option><option>USD</option><option>CDF</option></select>
        </label>
        <span style="font-size:.75rem;opacity:.7">Les montants ne sont jamais convertis : chaque devise a ses propres totaux. Pro forma exclues du chiffre d'affaires.</span>
    </form>

    <section style="{{ $card }}" class="dark:bg-gray-900">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem"><h2 style="font-weight:600">Chiffre d'affaires</h2><x-filament::button size="xs" color="gray" icon="heroicon-o-table-cells" wire:click="export('revenue')">Excel</x-filament::button></div>
        @if ($d['revenue'])
            <table style="width:100%;border-collapse:collapse"><thead><tr><th style="{{ $th }}">Devise</th><th style="{{ $th }};text-align:right">HT</th><th style="{{ $th }};text-align:right">TVA</th><th style="{{ $th }};text-align:right">TTC</th><th style="{{ $th }};text-align:right">Factures</th><th style="{{ $th }};text-align:right">Avoirs</th></tr></thead>
            <tbody>@foreach ($d['revenue'] as $c => $v)<tr><td style="{{ $td }}">{{ $c }}</td><td style="{{ $tdr }};font-weight:600">{{ $m($v['ht'], $c) }}</td><td style="{{ $tdr }}">{{ $m($v['tax'], $c) }}</td><td style="{{ $tdr }}">{{ $m($v['ttc'], $c) }}</td><td style="{{ $tdr }}">{{ $v['count'] }}</td><td style="{{ $tdr }}">{{ $v['credit_notes'] }}</td></tr>@endforeach</tbody></table>
        @else <p style="opacity:.7">Aucune facture émise sur la période.</p> @endif
    </section>

    <section style="{{ $card }}" class="dark:bg-gray-900">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem"><h2 style="font-weight:600">Encaissements par mode de paiement</h2><x-filament::button size="xs" color="gray" icon="heroicon-o-table-cells" wire:click="export('collections')">Excel</x-filament::button></div>
        <p style="font-size:.85rem;margin-bottom:.5rem">Rapprochement automatique : <strong>{{ $d['auto']['rate'] === null ? '—' : num($d['auto']['rate'], 1, 'fr').' %' }}</strong> ({{ $d['auto']['automatic'] }} sur {{ $d['auto']['total'] }} encaissement(s) de la période rapprochés sans saisie)</p>
        @forelse ($d['collections'] as $c => $methods)
            <table style="width:100%;border-collapse:collapse;margin-bottom:.5rem"><thead><tr><th style="{{ $th }}">Mode ({{ $c }})</th><th style="{{ $th }};text-align:right">Nombre</th><th style="{{ $th }};text-align:right">Montant</th></tr></thead>
            <tbody>@foreach ($methods as $k => $v)<tr><td style="{{ $td }}">{{ \App\Models\Payment::METHODS[$k] ?? $k }}</td><td style="{{ $tdr }}">{{ $v['count'] }}</td><td style="{{ $tdr }}">{{ $m($v['total'], $c) }}</td></tr>@endforeach
            <tr><td style="{{ $td }};font-weight:600">Total</td><td style="{{ $tdr }}">{{ collect($methods)->sum('count') }}</td><td style="{{ $tdr }};font-weight:600">{{ $m(collect($methods)->sum('total'), $c) }}</td></tr></tbody></table>
        @empty <p style="opacity:.7">Aucun encaissement sur la période.</p> @endforelse
    </section>

    <section style="{{ $card }}" class="dark:bg-gray-900">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem"><h2 style="font-weight:600">Balance âgée des créances au {{ \Illuminate\Support\Carbon::parse($d['filters']['to'])->format('d/m/Y') }}</h2><x-filament::button size="xs" color="gray" icon="heroicon-o-table-cells" wire:click="export('aging')">Excel</x-filament::button></div>
        @if ($d['aging']['rows'])
            <table style="width:100%;border-collapse:collapse"><thead><tr><th style="{{ $th }}">Client</th>@foreach (\App\Services\FinanceReports::AGING_BUCKETS as $label)<th style="{{ $th }};text-align:right">{{ $label }}</th>@endforeach<th style="{{ $th }};text-align:right">Total</th></tr></thead>
            <tbody>
                @foreach ($d['aging']['rows'] as $r)<tr><td style="{{ $td }}">{{ $r['client'] }} <span style="opacity:.6">({{ $r['currency'] }})</span></td>@foreach (array_keys(\App\Services\FinanceReports::AGING_BUCKETS) as $b)<td style="{{ $tdr }}{{ $b === '90+' && $r[$b] > 0 ? ';color:#dc2626;font-weight:600' : '' }}">{{ $r[$b] ? $m($r[$b], $r['currency']) : '—' }}</td>@endforeach<td style="{{ $tdr }};font-weight:600">{{ $m($r['total'], $r['currency']) }}</td></tr>@endforeach
                @foreach ($d['aging']['totals'] as $c => $t)<tr><td style="{{ $td }};font-weight:600">Total {{ $c }}</td>@foreach (array_keys(\App\Services\FinanceReports::AGING_BUCKETS) as $b)<td style="{{ $tdr }};font-weight:600">{{ $m($t[$b], $c) }}</td>@endforeach<td style="{{ $tdr }};font-weight:700">{{ $m($t['total'], $c) }}</td></tr>@endforeach
            </tbody></table>
        @else <p style="opacity:.7">Aucune créance en cours.</p> @endif
    </section>

    <section style="{{ $card }}" class="dark:bg-gray-900">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem"><h2 style="font-weight:600">Dépenses</h2><x-filament::button size="xs" color="gray" icon="heroicon-o-table-cells" wire:click="export('expenses')">Excel</x-filament::button></div>
        @if ($d['expenses']['without_receipt'])<p style="color:#b45309;font-size:.85rem;margin-bottom:.5rem">{{ $d['expenses']['without_receipt'] }} dépense(s) de la période sans justificatif.</p>@endif
        @forelse ($d['expenses']['by_currency'] as $c => $v)
            <table style="width:100%;border-collapse:collapse;margin-bottom:.5rem"><thead><tr><th style="{{ $th }}">Catégorie ({{ $c }})</th><th style="{{ $th }};text-align:right">Montant</th></tr></thead>
            <tbody>@foreach ($v['categories'] as $cat => $amt)<tr><td style="{{ $td }}">{{ \App\Models\Expense::CATEGORIES[$cat] ?? $cat }}</td><td style="{{ $tdr }}">{{ $m($amt, $c) }}</td></tr>@endforeach
            <tr><td style="{{ $td }};font-weight:600">Total</td><td style="{{ $tdr }};font-weight:600">{{ $m($v['total'], $c) }}</td></tr></tbody></table>
        @empty <p style="opacity:.7">Aucune dépense sur la période.</p> @endforelse
    </section>

    <section style="{{ $card }}" class="dark:bg-gray-900">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem"><h2 style="font-weight:600">Rentabilité des projets</h2><x-filament::button size="xs" color="gray" icon="heroicon-o-table-cells" wire:click="export('margins')">Excel</x-filament::button></div>
        <p style="font-size:.8rem;opacity:.7;margin-bottom:.5rem">Recettes HT facturées (hors pro forma, avoirs déduits) moins les coûts réels saisis dans le projet. Tous projets confondus, sans filtre de période.</p>
        @if ($d['margins']->isNotEmpty())
            <table style="width:100%;border-collapse:collapse"><thead><tr><th style="{{ $th }}">Projet</th><th style="{{ $th }};text-align:right">Recettes HT</th><th style="{{ $th }};text-align:right">Coûts réels</th><th style="{{ $th }};text-align:right">Marge</th><th style="{{ $th }};text-align:right">%</th></tr></thead>
            <tbody>@foreach ($d['margins'] as $p)<tr>
                <td style="{{ $td }}"><a href="{{ \App\Filament\Resources\ProjectResource::getUrl('view', ['record' => $p['project']]) }}" style="text-decoration:underline">{{ $p['code'] }}</a> {{ $p['name'] }}@if ($p['unconverted'])<span style="color:#b45309"> · {{ $p['unconverted'] }} facture(s) sans taux, non comptée(s)</span>@endif</td>
                <td style="{{ $tdr }}">{{ $m($p['revenue'], $p['currency']) }}</td><td style="{{ $tdr }}">{{ $m($p['costs'], $p['currency']) }}</td>
                <td style="{{ $tdr }};font-weight:600;color:{{ $p['margin'] < 0 ? '#dc2626' : 'inherit' }}">{{ $m($p['margin'], $p['currency']) }}</td>
                <td style="{{ $tdr }}">{{ $p['margin_pct'] === null ? '—' : num($p['margin_pct'], 1).' %' }}</td></tr>@endforeach</tbody></table>
        @else <p style="opacity:.7">Aucun projet.</p> @endif
    </section>
</x-filament-panels::page>
