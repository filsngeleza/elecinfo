<x-filament-panels::page>
    @php
        $card = 'background:var(--color-white,#fff);border:1px solid rgba(127,127,127,.2);border-radius:12px;padding:1rem 1.25rem';
        $th = 'text-align:left;font-size:.8rem;opacity:.7;padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.25)';
        $td = 'padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.12)';
        $tdr = $td.';text-align:right;white-space:nowrap';
        $rows = $this->rows();
        $n = fn ($v) => num((float) $v, fmod((float) $v, 1) ? 2 : 0, 'fr');
    @endphp
    <section style="{{ $card }}" class="dark:bg-gray-900">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;margin-bottom:.75rem">
            <p style="font-size:.85rem;opacity:.75">Articles dont le disponible, augmenté des quantités déjà commandées, est au seuil ou en dessous. Quantité suggérée = la plus grande entre la quantité de réapprovisionnement et le manque jusqu'au seuil.</p>
            @if ($rows && auth()->user()->can('purchases.request'))
                <x-filament::button icon="heroicon-o-clipboard-document-list" wire:click="createRequest">Créer la demande d'achat</x-filament::button>
            @endif
        </div>
        <table style="width:100%;border-collapse:collapse;font-size:.9rem">
            <thead><tr><th style="{{ $th }}">Article</th><th style="{{ $th }};text-align:right">Disponible</th><th style="{{ $th }};text-align:right">Seuil</th><th style="{{ $th }};text-align:right">Déjà commandé</th><th style="{{ $th }};text-align:right">Suggestion</th><th style="{{ $th }}">Fournisseur préféré</th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td style="{{ $td }}"><a href="{{ \App\Filament\Resources\StockItemResource::getUrl('view', ['record' => $r['item']]) }}" style="text-decoration:underline">{{ $r['item']->sku }}</a> {{ $r['item']->name }}</td>
                        <td style="{{ $tdr }};color:#dc2626;font-weight:600">{{ $n($r['available']) }} {{ $r['item']->unit }}</td>
                        <td style="{{ $tdr }}">{{ $n($r['item']->min_qty) }}</td>
                        <td style="{{ $tdr }}">{{ $n($r['on_order']) }}</td>
                        <td style="{{ $tdr }};font-weight:700">{{ $n($r['suggested']) }}</td>
                        <td style="{{ $td }}">{{ $r['supplier'] ? $r['supplier']->name.' · '.money((float) $r['supplier']->pivot->unit_price, $r['supplier']->pivot->currency, 'fr') : 'Aucun fournisseur renseigné' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="{{ $td }};opacity:.7">Aucun article sous le seuil.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</x-filament-panels::page>
