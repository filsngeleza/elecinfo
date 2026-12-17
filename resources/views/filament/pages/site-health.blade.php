<x-filament-panels::page>
    @php
        $r = $this->getReport();
        $card = 'background:var(--color-white,#fff);border:1px solid rgba(127,127,127,.2);border-radius:12px;padding:1rem 1.25rem';
        $colors = ['ok' => '#1A8C44', 'warning' => '#B26A00', 'fail' => '#B42318'];
        $labels = ['ok' => 'Bon', 'warning' => 'À surveiller', 'fail' => 'Problème'];
        $site = rtrim(config('app.url'), '/');
    @endphp

    <section style="{{ $card }};border-left:6px solid {{ $colors[$r['overall']] }}" class="dark:bg-gray-900">
        <p style="font-size:1.25rem;font-weight:700;color:{{ $colors[$r['overall']] }}">
            État général : {{ $labels[$r['overall']] }}
        </p>
        <p style="font-size:.85rem;opacity:.75;margin-top:.25rem">
            Contrôlé à {{ now()->timezone(config('elecinfo.timezone'))->format('H:i') }} (heure de Kinshasa).
            @if ($r['release']) Version en ligne : {{ $r['release'] }}@if ($r['deployed_at']), mise en ligne le {{ \Illuminate\Support\Carbon::parse($r['deployed_at'])->timezone(config('elecinfo.timezone'))->format('d/m/Y à H:i') }}@endif. @endif
        </p>
    </section>

    <section style="{{ $card }}" class="dark:bg-gray-900">
        <h2 style="font-weight:600;margin-bottom:.5rem">Contrôles</h2>
        <table style="width:100%;font-size:.875rem">
            <tbody>
            @foreach ($r['checks'] as $c)
                <tr style="border-top:1px solid rgba(127,127,127,.15)">
                    <td style="padding:.45rem .75rem .45rem 0;white-space:nowrap"><span style="display:inline-block;width:.6rem;height:.6rem;border-radius:50%;background:{{ $colors[$c['status']] }};margin-right:.4rem"></span>{{ $c['label'] }}</td>
                    <td style="padding:.45rem .75rem .45rem 0;white-space:nowrap;color:{{ $colors[$c['status']] }};font-weight:600">{{ $labels[$c['status']] }}</td>
                    <td style="padding:.45rem 0">{{ $c['detail'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>

    <section style="{{ $card }}" class="dark:bg-gray-900">
        <h2 style="font-weight:600;margin-bottom:.5rem">Dernières erreurs (7 jours)</h2>
        @forelse ($r['errors'] as $e)
            <div style="border-top:1px solid rgba(127,127,127,.15);padding:.45rem 0;font-size:.825rem;{{ $e['resolved'] ? 'opacity:.55' : '' }}">
                <span style="opacity:.7">{{ \Illuminate\Support\Carbon::parse($e['time'])->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i') }} · {{ $e['level'] }}</span>
                @if ($e['resolved'])<span style="margin-left:.4rem;padding:.05rem .45rem;border-radius:999px;font-size:.7rem;font-weight:600;background:rgba(26,140,68,.12);color:#1A8C44">Résolue</span>@endif
                <p style="font-family:ui-monospace,monospace;word-break:break-word">{{ $e['message'] }}</p>
            </div>
        @empty
            <p style="font-size:.875rem;opacity:.75">Aucune erreur dans le journal ces 7 derniers jours.</p>
        @endforelse
    </section>

    <section style="{{ $card }}" class="dark:bg-gray-900">
        <h2 style="font-weight:600;margin-bottom:.5rem">Outils de suivi</h2>
        <ul style="font-size:.875rem;line-height:1.8;list-style:disc;padding-left:1.25rem">
            <li><a href="{{ $site }}/sante" target="_blank" rel="noopener" style="text-decoration:underline">Point de contrôle public /sante</a> : utilisé par la surveillance automatique (toutes les 30 minutes depuis GitHub).</li>
            <li><a href="https://pagespeed.web.dev/analysis?url={{ urlencode($site.'/fr') }}" target="_blank" rel="noopener" style="text-decoration:underline">PageSpeed Insights</a> : vitesse et qualité des pages.</li>
            <li><a href="https://search.google.com/search-console" target="_blank" rel="noopener" style="text-decoration:underline">Google Search Console</a> : indexation, recherches et positions dans Google.</li>
            <li><a href="https://www.bing.com/webmasters" target="_blank" rel="noopener" style="text-decoration:underline">Bing Webmaster Tools</a> : même chose pour Bing.</li>
            <li>Sauvegardes : console OVHcloud, Hébergements web, onglet « Bases de données », action « Restaurer une sauvegarde » (historique automatique).</li>
        </ul>
    </section>
</x-filament-panels::page>
