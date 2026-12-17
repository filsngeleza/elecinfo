<x-filament-panels::page>
    @php
        $card = 'background:var(--color-white,#fff);border:1px solid rgba(127,127,127,.2);border-radius:12px;padding:1rem 1.25rem';
        $input = 'border:1px solid rgba(127,127,127,.35);border-radius:8px;padding:.35rem .5rem;background:transparent';
        $th = 'text-align:left;font-size:.8rem;opacity:.7;padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.25)';
        $td = 'padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.12)';
        $tdr = $td.';text-align:right;white-space:nowrap';
        [$from, $to] = $this->period();
        $rows = $this->rows();
        $h = fn ($v) => num((float) $v, fmod((float) $v, 1) ? 2 : 0, 'fr').' h';
    @endphp
    <div style="{{ $card }};display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end" class="dark:bg-gray-900">
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Du<input type="date" wire:model.live="from" value="{{ $from->format('Y-m-d') }}" style="{{ $input }}"></label>
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Au<input type="date" wire:model.live="to" value="{{ $to->format('Y-m-d') }}" style="{{ $input }}"></label>
        <x-filament::button size="sm" color="gray" icon="heroicon-o-table-cells" wire:click="export">Exporter (Excel)</x-filament::button>
    </div>
    <section style="{{ $card }}" class="dark:bg-gray-900">
        <table style="width:100%;border-collapse:collapse;font-size:.9rem">
            <thead><tr><th style="{{ $th }}">Employé</th><th style="{{ $th }}">Service</th><th style="{{ $th }};text-align:right">Interventions</th><th style="{{ $th }};text-align:right">Heures déclarées</th><th style="{{ $th }};text-align:right">Total</th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td style="{{ $td }}"><a href="{{ \App\Filament\Resources\EmployeeResource::getUrl('view', ['record' => $r['employee']]) }}" style="text-decoration:underline">{{ $r['employee']->name }}</a></td>
                        <td style="{{ $td }}">{{ $r['employee']->department ?? '—' }}</td>
                        <td style="{{ $tdr }}">{{ $h($r['tickets']) }}</td>
                        <td style="{{ $tdr }}">{{ $h($r['logs']) }}</td>
                        <td style="{{ $tdr }};font-weight:600">{{ $h($r['total']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="{{ $td }};opacity:.7">Aucun employé.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p style="font-size:.75rem;opacity:.7;margin-top:.75rem">Interventions : temps pointé dans l'application technicien (compte relié au dossier). Heures déclarées : saisies dans le dossier de l'employé (bureau, atelier, chantier, formation…).</p>
    </section>
</x-filament-panels::page>
