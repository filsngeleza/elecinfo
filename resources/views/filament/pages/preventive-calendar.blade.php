<x-filament-panels::page>
    @php
        $card = 'background:var(--color-white,#fff);border:1px solid rgba(127,127,127,.2);border-radius:12px;padding:1rem 1.25rem';
        $input = 'border:1px solid rgba(127,127,127,.35);border-radius:8px;padding:.35rem .5rem;background:transparent';
        $weeks = $this->visits();
    @endphp
    <div style="{{ $card }};display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end" class="dark:bg-gray-900">
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Période
            <select wire:model.live="days" style="{{ $input }}">@foreach ([30 => '30 jours', 90 => '3 mois', 180 => '6 mois', 365 => '12 mois'] as $d => $l)<option value="{{ $d }}">{{ $l }}</option>@endforeach</select>
        </label>
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Client
            <select wire:model.live="client" style="{{ $input }}"><option value="">Tous</option>@foreach ($this->clients() as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
        </label>
        <label style="display:flex;flex-direction:column;font-size:.8rem;gap:.25rem">Technicien
            <select wire:model.live="technician" style="{{ $input }}"><option value="">Tous</option>@foreach ($this->technicians() as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
        </label>
        <span style="font-size:.75rem;opacity:.7">Les échéances « prévues » deviennent des ordres de travail selon le délai de prévenance de leur plan.</span>
    </div>

    @forelse ($weeks as $week => $visits)
        <section style="{{ $card }}" class="dark:bg-gray-900">
            <h2 style="font-weight:600;margin-bottom:.5rem">Semaine du {{ \Illuminate\Support\Carbon::parse($week)->format('d/m/Y') }}</h2>
            <table style="width:100%;border-collapse:collapse;font-size:.9rem">
                @foreach ($visits as $v)
                    <tr style="border-top:1px solid rgba(127,127,127,.15)">
                        <td style="padding:.4rem .5rem;white-space:nowrap;{{ $v['late'] ? 'color:#dc2626;font-weight:600' : '' }}">{{ $v['date']->format('d/m') }}</td>
                        <td style="padding:.4rem .5rem">{{ $v['client'] }}<br><span style="opacity:.7;font-size:.8rem">{{ $v['site'] }}</span></td>
                        <td style="padding:.4rem .5rem">{{ $v['equipment'] }}<br><span style="opacity:.7;font-size:.8rem">{{ $v['what'] }}</span></td>
                        <td style="padding:.4rem .5rem">{{ $v['technicians'] ?: '—' }}</td>
                        <td style="padding:.4rem .5rem;text-align:right">
                            @if ($v['ticket'])<a href="{{ \App\Filament\Resources\TicketResource::getUrl('view', ['record' => $v['ticket']]) }}" style="text-decoration:underline">{{ $v['ticket']->reference }}</a>@else<span style="opacity:.7">Prévue</span>@endif
                        </td>
                    </tr>
                @endforeach
            </table>
        </section>
    @empty
        <div style="{{ $card }}" class="dark:bg-gray-900"><p style="opacity:.7">Aucune visite préventive sur la période. Créez des plans de maintenance pour les types d'équipement suivis.</p></div>
    @endforelse
</x-filament-panels::page>
