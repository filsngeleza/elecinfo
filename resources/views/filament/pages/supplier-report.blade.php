<x-filament-panels::page>
    @php
        $card = 'background:var(--color-white,#fff);border:1px solid rgba(127,127,127,.2);border-radius:12px;padding:1rem 1.25rem';
        $input = 'border:1px solid rgba(127,127,127,.35);border-radius:8px;padding:.35rem .5rem;background:transparent';
        $th = 'text-align:left;font-size:.8rem;opacity:.7;padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.25)';
        $td = 'padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.12)';
        $tdr = $td.';text-align:right;white-space:nowrap';
        [$from, $to] = $this->period();
        $rows = $this->rows();
    @endphp
    <div style="{{ $card }};display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end" class="dark:bg-gray-900">
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Du<input type="date" wire:model.live="from" value="{{ $from->format('Y-m-d') }}" style="{{ $input }}"></label>
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Au<input type="date" wire:model.live="to" value="{{ $to->format('Y-m-d') }}" style="{{ $input }}"></label>
        <x-filament::button size="sm" color="gray" icon="heroicon-o-table-cells" wire:click="export">Exporter (Excel)</x-filament::button>
    </div>
    <section style="{{ $card }}" class="dark:bg-gray-900">
        <table style="width:100%;border-collapse:collapse;font-size:.9rem">
            <thead><tr><th style="{{ $th }}">Fournisseur</th><th style="{{ $th }};text-align:right">Commandes</th><th style="{{ $th }};text-align:right">Total acheté</th><th style="{{ $th }};text-align:right">Livraison à l'heure</th><th style="{{ $th }};text-align:right">Note moyenne</th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td style="{{ $td }}"><a href="{{ \App\Filament\Resources\SupplierResource::getUrl('view', ['record' => $r['supplier']]) }}" style="text-decoration:underline">{{ $r['supplier']->name }}</a></td>
                        <td style="{{ $tdr }}">{{ $r['orders'] }}</td>
                        <td style="{{ $tdr }};font-weight:600">{{ money($r['total_usd'], 'USD', 'fr') }}</td>
                        <td style="{{ $tdr }}">{{ $r['delivery']['rate'] === null ? '—' : num($r['delivery']['rate'], 1, 'fr').' % ('.$r['delivery']['on_time'].'/'.$r['delivery']['measured'].')' }}</td>
                        <td style="{{ $tdr }}">{{ $r['rating']['overall'] === null ? '—' : num($r['rating']['overall'], 1, 'fr').' / 5' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="{{ $td }};opacity:.7">Aucun fournisseur.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p style="font-size:.75rem;opacity:.7;margin-top:.75rem">Total acheté : bons de commande émis sur la période (hors annulés), convertis en USD au taux figé à l'émission. Livraison à l'heure : commandes entièrement reçues au plus tard à la date promise, sur l'ensemble de l'historique.</p>
    </section>
</x-filament-panels::page>
