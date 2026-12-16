<x-filament-panels::page>
    @php
        $s = $this->getSummary();
        $max = max(1, max($s['series'] ?: [0]));
        $perVisit = $s['entries'] ? number_format($s['views'] / $s['entries'], 1, ',', ' ') : '–';
        $card = 'background:var(--color-white,#fff);border:1px solid rgba(127,127,127,.2);border-radius:12px;padding:1rem 1.25rem';
        $fmt = fn ($n) => number_format((int) $n, 0, ',', ' ');
        $totalDevice = max(1, array_sum(array_column($s['devices'], 'views')));
        $totalLocale = max(1, array_sum(array_column($s['locales'], 'views')));
    @endphp

    <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center">
        @foreach (\App\Filament\Pages\SiteStatistics::PERIODS as $d => $label)
            <x-filament::button size="sm" :color="$this->days === $d ? 'primary' : 'gray'" wire:click="setDays({{ $d }})">{{ $label }}</x-filament::button>
        @endforeach
        <span style="font-size:.8rem;opacity:.7;margin-left:.5rem">Du {{ $s['from']->format('d/m/Y') }} au {{ $s['to']->format('d/m/Y') }} (heure de Kinshasa)</span>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem">
        <div style="{{ $card }}" class="dark:bg-gray-900">
            <p style="font-size:.85rem;opacity:.75">Visites</p>
            <p style="font-size:1.9rem;font-weight:700">{{ $fmt($s['entries']) }}</p>
            @if ($t = \App\Filament\Pages\SiteStatistics::trend($s['entries'], $s['prev_entries']))<p style="font-size:.75rem;opacity:.7">{{ $t }}</p>@endif
        </div>
        <div style="{{ $card }}" class="dark:bg-gray-900">
            <p style="font-size:.85rem;opacity:.75">Pages vues</p>
            <p style="font-size:1.9rem;font-weight:700">{{ $fmt($s['views']) }}</p>
            @if ($t = \App\Filament\Pages\SiteStatistics::trend($s['views'], $s['prev_views']))<p style="font-size:.75rem;opacity:.7">{{ $t }}</p>@endif
        </div>
        <div style="{{ $card }}" class="dark:bg-gray-900">
            <p style="font-size:.85rem;opacity:.75">Pages par visite</p>
            <p style="font-size:1.9rem;font-weight:700">{{ $perVisit }}</p>
        </div>
    </div>

    <section style="{{ $card }}" class="dark:bg-gray-900">
        <h2 style="font-weight:600;margin-bottom:.75rem">Pages vues par jour</h2>
        <div role="img" aria-label="Pages vues par jour sur la période" style="display:flex;align-items:flex-end;gap:2px;height:160px">
            @foreach ($s['series'] as $day => $n)
                <div title="{{ \Illuminate\Support\Carbon::parse($day)->format('d/m') }} : {{ $n }} page(s) vue(s)" style="flex:1;min-width:2px;height:{{ max(1, round($n / $max * 100)) }}%;background:{{ $n ? '#1A8C44' : 'rgba(127,127,127,.2)' }};border-radius:3px 3px 0 0"></div>
            @endforeach
        </div>
        <div style="display:flex;justify-content:space-between;font-size:.75rem;opacity:.7;margin-top:.35rem">
            <span>{{ $s['from']->format('d/m') }}</span><span>maximum {{ $fmt($max) }} / jour</span><span>{{ $s['to']->format('d/m') }}</span>
        </div>
    </section>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:1rem">
        <section style="{{ $card }}" class="dark:bg-gray-900">
            <h2 style="font-weight:600;margin-bottom:.5rem">Pages les plus vues</h2>
            <table style="width:100%;font-size:.875rem">
                <thead><tr style="text-align:left;opacity:.7"><th style="padding:.3rem 0">Page</th><th style="text-align:right">Vues</th><th style="text-align:right">Entrées</th></tr></thead>
                <tbody>
                @forelse ($s['pages'] as $r)
                    <tr style="border-top:1px solid rgba(127,127,127,.15)">
                        <td style="padding:.35rem .5rem .35rem 0;word-break:break-all"><a href="{{ url($r['value']) }}" target="_blank" rel="noopener">{{ $r['value'] }}</a></td>
                        <td style="text-align:right">{{ $fmt($r['views']) }}</td><td style="text-align:right">{{ $fmt($r['entries']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" style="padding:.5rem 0;opacity:.7">Aucune visite enregistrée sur la période.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>

        <section style="{{ $card }}" class="dark:bg-gray-900">
            <h2 style="font-weight:600;margin-bottom:.5rem">D'où viennent les visiteurs</h2>
            <table style="width:100%;font-size:.875rem">
                <thead><tr style="text-align:left;opacity:.7"><th style="padding:.3rem 0">Source</th><th style="text-align:right">Visites</th></tr></thead>
                <tbody>
                @forelse ($s['sources'] as $r)
                    <tr style="border-top:1px solid rgba(127,127,127,.15)"><td style="padding:.35rem 0">{{ $r['value'] }}</td><td style="text-align:right">{{ $fmt($r['entries']) }}</td></tr>
                @empty
                    <tr><td colspan="2" style="padding:.5rem 0;opacity:.7">Aucune donnée.</td></tr>
                @endforelse
                </tbody>
            </table>

            <h2 style="font-weight:600;margin:1.25rem 0 .5rem">Appareils</h2>
            @forelse ($s['devices'] as $r)
                <p style="font-size:.875rem;display:flex;justify-content:space-between"><span>{{ ucfirst($r['value']) }}</span><span>{{ round($r['views'] / $totalDevice * 100) }} %</span></p>
            @empty
                <p style="font-size:.875rem;opacity:.7">Aucune donnée.</p>
            @endforelse

            <h2 style="font-weight:600;margin:1.25rem 0 .5rem">Langue des pages</h2>
            @forelse ($s['locales'] as $r)
                <p style="font-size:.875rem;display:flex;justify-content:space-between"><span>{{ $r['value'] === 'fr' ? 'Français' : 'Anglais' }}</span><span>{{ round($r['views'] / $totalLocale * 100) }} %</span></p>
            @empty
                <p style="font-size:.875rem;opacity:.7">Aucune donnée.</p>
            @endforelse
        </section>
    </div>

    <p style="font-size:.8rem;opacity:.75">
        Mesure interne sans cookie : seuls des compteurs par jour sont enregistrés (page, source, type d'appareil, langue), sans adresse IP ni identifiant.
        Les robots, les visites de l'équipe connectée au back-office et les navigateurs qui demandent à ne pas être suivis (Do Not Track, GPC) ne sont pas comptés.
        Une « visite » est une arrivée sur le site depuis un autre site ou en accès direct. Pour les recherches Google (mots-clés, positions), voir la Google Search Console.
    </p>
</x-filament-panels::page>
