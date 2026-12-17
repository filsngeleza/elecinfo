<x-filament-panels::page>
    @php
        $card = 'background:var(--color-white,#fff);border:1px solid rgba(127,127,127,.2);border-radius:12px;padding:1rem 1.25rem';
        $input = 'border:1px solid rgba(127,127,127,.35);border-radius:8px;padding:.35rem .5rem;background:transparent';
        $th = 'font-size:.75rem;opacity:.75;padding:.35rem .3rem;border-bottom:1px solid rgba(127,127,127,.25);text-align:center;white-space:nowrap';
        $td = 'padding:.25rem .3rem;border-bottom:1px solid rgba(127,127,127,.12);vertical-align:top;min-width:6.5rem';
        $colors = ['leave' => '#FDE2E1;color:#8A1C14', 'ticket' => '#DDEBFF;color:#123A73', 'training' => '#FFF1C7;color:#6B4A00', 'project' => '#DFF3E4;color:#0B5E33'];
        $from = $this->from();
        $rows = $this->rows();
        $days = [];
        for ($i = 0; $i < 14; $i++) { $days[] = $from->copy()->addDays($i); }
    @endphp
    <div style="{{ $card }};display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end" class="dark:bg-gray-900">
        <x-filament::button size="sm" color="gray" icon="heroicon-o-chevron-left" wire:click="shift(-1)">Semaine précédente</x-filament::button>
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Semaine du<input type="date" wire:model.live="start" value="{{ $from->format('Y-m-d') }}" style="{{ $input }}"></label>
        <x-filament::button size="sm" color="gray" icon="heroicon-o-chevron-right" icon-position="after" wire:click="shift(1)">Semaine suivante</x-filament::button>
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Équipe
            <select wire:model.live="team" style="{{ $input }}"><option value="">Tout le personnel</option>@foreach ($this->teams() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
        </label>
        <span style="font-size:.75rem;display:flex;gap:.5rem;flex-wrap:wrap">
            @foreach (['leave' => 'Absence', 'ticket' => 'Intervention', 'training' => 'Formation', 'project' => 'Projet'] as $k => $l)<span style="background:{{ $colors[$k] }};border-radius:6px;padding:.1rem .4rem">{{ $l }}</span>@endforeach
        </span>
    </div>
    <section style="{{ $card }};overflow-x:auto" class="dark:bg-gray-900">
        <table style="border-collapse:collapse;font-size:.8rem;width:100%">
            <thead><tr><th style="{{ $th }};text-align:left">Employé</th>@foreach ($days as $d)<th style="{{ $th }}{{ $d->isWeekend() ? ';opacity:.45' : '' }}">{{ $d->translatedFormat('D d/m') }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td style="{{ $td }};font-weight:600;white-space:nowrap">{{ $r['employee']->name }}<br><span style="font-weight:400;opacity:.7">{{ $r['employee']->job_title }}</span></td>
                        @foreach ($r['days'] as $day => $items)
                            <td style="{{ $td }}">@foreach ($items as $it)<div style="background:{{ $colors[$it['type']] }};border-radius:6px;padding:.1rem .3rem;margin-bottom:.15rem">{{ $it['label'] }}</div>@endforeach</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="15" style="{{ $td }};opacity:.7">Aucun employé actif. Créez les dossiers dans « Employés ».</td></tr>
                @endforelse
            </tbody>
        </table>
        <p style="font-size:.75rem;opacity:.7;margin-top:.75rem">Absences : congés validés. Interventions : celles où la personne est affectée, à l'heure prévue. Projets : membres du projet sur la période et taux d'allocation.</p>
    </section>
</x-filament-panels::page>
