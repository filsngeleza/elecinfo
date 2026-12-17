<x-filament-panels::page>
    @php
        $card = 'background:var(--color-white,#fff);border:1px solid rgba(127,127,127,.2);border-radius:12px;padding:1rem 1.25rem';
        $input = 'border:1px solid rgba(127,127,127,.35);border-radius:8px;padding:.35rem .5rem;background:transparent';
        $th = 'text-align:left;font-size:.8rem;opacity:.7;padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.25)';
        $td = 'padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.12)';
        $tdr = $td.';text-align:right;white-space:nowrap';
        $v = $this->valuation();
    @endphp
    <div style="{{ $card }};display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end" class="dark:bg-gray-900">
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Date
            <input type="date" wire:model.live="date" value="{{ $v['date']->format('Y-m-d') }}" max="{{ today(config('elecinfo.timezone'))->format('Y-m-d') }}" style="{{ $input }}">
        </label>
        <x-filament::button size="sm" color="gray" icon="heroicon-o-table-cells" wire:click="export">Exporter (Excel)</x-filament::button>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem">
        <div style="{{ $card }}" class="dark:bg-gray-900"><p style="font-size:.85rem;opacity:.75">Valeur au {{ $v['date']->format('d/m/Y') }} (USD)</p><p style="font-size:1.6rem;font-weight:700">{{ money($v['total_usd'], 'USD', 'fr') }}</p></div>
        <div style="{{ $card }}" class="dark:bg-gray-900"><p style="font-size:.85rem;opacity:.75">Valeur (CDF)</p><p style="font-size:1.6rem;font-weight:700">{{ $v['total_cdf'] === null ? '—' : money($v['total_cdf'], 'CDF', 'fr') }}</p><p style="font-size:.75rem;opacity:.7">{{ $v['rate'] ? 'Taux du jour ou précédent : '.num($v['rate'], 2, 'fr').' CDF/USD' : 'Aucun taux de change saisi à cette date (Finance → Taux de change).' }}</p></div>
    </div>
    <section style="{{ $card }}" class="dark:bg-gray-900">
        <table style="width:100%;border-collapse:collapse;font-size:.9rem">
            <thead><tr><th style="{{ $th }}">Article</th><th style="{{ $th }};text-align:right">Quantité</th><th style="{{ $th }};text-align:right">CMP</th><th style="{{ $th }};text-align:right">Valeur</th></tr></thead>
            <tbody>
                @forelse ($v['rows'] as $r)
                    <tr><td style="{{ $td }}">{{ $r['item']->sku }} {{ $r['item']->name }}</td><td style="{{ $tdr }}">{{ num($r['qty'], fmod($r['qty'], 1) ? 2 : 0, 'fr') }} {{ $r['item']->unit }}</td><td style="{{ $tdr }}">{{ money($r['avg_cost'], 'USD', 'fr') }}</td><td style="{{ $tdr }};font-weight:600">{{ money($r['value'], 'USD', 'fr') }}</td></tr>
                @empty
                    <tr><td colspan="4" style="{{ $td }};opacity:.7">Aucun stock à cette date.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p style="font-size:.75rem;opacity:.7;margin-top:.75rem">Méthode : coût moyen pondéré recalculé à chaque réception (à faire valider par le comptable). Valeur = quantité en stock × CMP après le dernier mouvement de la date choisie.</p>
    </section>
</x-filament-panels::page>
