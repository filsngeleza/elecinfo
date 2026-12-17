<x-filament-panels::page>
    @php
        $d = $this->getData();
        $card = 'border:1px solid rgba(127,127,127,.2);border-radius:12px;padding:1rem 1.25rem';
        $td = 'padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.12)';
    @endphp
    <p style="font-size:.85rem;opacity:.8">Toutes ces aides fonctionnent localement (mots-clés et statistiques sur l'historique), sans service d'IA externe ni abonnement. Ce sont des propositions : la décision reste humaine.</p>

    <section style="{{ $card }}">
        <h2 style="font-weight:600;margin-bottom:.5rem">Qualification des demandes</h2>
        <p style="font-size:.85rem">{{ $d['classification']['pending'] }} suggestion(s) en attente de validation.</p>
        <table style="width:100%;border-collapse:collapse;margin-top:.5rem"><tbody>
            @foreach (\App\Models\AiSuggestion::FIELDS as $k => $label)
                @php $s = $d['classification'][$k] ?? null; @endphp
                <tr><td style="{{ $td }}">{{ $label }}</td><td style="{{ $td }}">{{ $s ? $s['reviewed'].' validée(s), '.$s['corrected'].' corrigée(s)' : 'Aucune validation' }}</td>
                    <td style="{{ $td }};font-weight:600">Taux de correction : {{ $s && $s['rate'] !== null ? num($s['rate'], 1, 'fr').' %' : '—' }}</td></tr>
            @endforeach
        </tbody></table>
    </section>

    <section style="{{ $card }}">
        <h2 style="font-weight:600;margin-bottom:.5rem">Assistant du site public</h2>
        <p style="font-size:.85rem">État : <strong>{{ $d['assistant_enabled'] ? 'affiché sur le site' : 'désactivé' }}</strong> (Paramètres → Aide automatique). 30 derniers jours : {{ $d['questions'] }} question(s), {{ $d['answered'] }} avec réponse.</p>
        @if ($d['unanswered']->isNotEmpty())
            <p style="font-size:.85rem;margin-top:.5rem">Questions restées sans réponse (à couvrir par la FAQ ou les pages du site) :</p>
            <ul style="font-size:.85rem;margin-top:.25rem">@foreach ($d['unanswered'] as $u)<li style="{{ $td }}">{{ \Illuminate\Support\Carbon::parse($u->created_at)->timezone(config('elecinfo.timezone'))->format('d/m H:i') }} · {{ strtoupper($u->locale) }} · {{ $u->question }}</li>@endforeach</ul>
        @endif
        <p style="font-size:.75rem;opacity:.7;margin-top:.5rem">Les questions sont conservées {{ config('ai.assistant.log_days') }} jours, sans adresse IP.</p>
    </section>
</x-filament-panels::page>
