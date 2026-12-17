<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 18mm 18mm 22mm 18mm; }
    body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 9pt; color: #0C1E26; line-height: 1.4; }
    h1 { font-size: 16pt; color: #0B5E33; margin: 0; }
    h2 { font-size: 10.5pt; color: #0B5E33; margin: 16px 0 6px; border-bottom: 1px solid #D5DDD8; padding-bottom: 3px; }
    .muted { color: #5E6B73; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #0B5E33; color: #fff; text-align: left; padding: 5px; font-size: 8pt; }
    td { padding: 5px; border-bottom: 1px solid #E3E8E5; vertical-align: top; }
    .r { text-align: right; white-space: nowrap; }
    .kpi td { width: 25%; background: #EEF2EF; border: 0; border-top: 3px solid #3DAE49; }
    .kpi .v { font-size: 13pt; font-weight: bold; color: #0B5E33; }
    .alert { color: #B42318; font-weight: bold; }
    .footer { position: fixed; bottom: -14mm; left: 0; right: 0; font-size: 7pt; color: #5E6B73; text-align: center; border-top: 1px solid #1A8C44; padding-top: 4px; }
</style>
</head>
<body>
<div class="footer">ELECINFO · {{ $company['address'] }}, {{ $company['city'] }} · {{ implode(' · ', $company['phones']) }} · Rapport généré le {{ now(config('elecinfo.timezone'))->format('d/m/Y H:i') }}</div>
<table><tr><td style="border:0"><img src="{{ $logo }}" style="height:34px"></td><td style="border:0" class="r"><h1>Rapport de projet</h1><span class="muted">Période du {{ $start->format('d/m/Y') }} au {{ $end->format('d/m/Y') }}</span></td></tr></table>

<h2>{{ $p->code }} · {{ $p->title }}</h2>
<table>
    <tr><td style="width:25%" class="muted">Client</td><td>{{ $p->client?->name }}</td><td class="muted">Chef de projet</td><td>{{ $p->manager?->name ?? '—' }}</td></tr>
    <tr><td class="muted">Type</td><td>{{ \App\Models\Project::TYPES[$p->type] ?? $p->type }}</td><td class="muted">Statut</td><td>{{ \App\Models\Project::STATUSES[$p->status] ?? $p->status }}</td></tr>
    <tr><td class="muted">Début</td><td>{{ $p->start_date?->format('d/m/Y') ?? '—' }}</td><td class="muted">Fin prévue (référence)</td><td>{{ $p->end_date?->format('d/m/Y') ?? '—' }} ({{ $p->baseline_end_date?->format('d/m/Y') ?? '—' }})</td></tr>
</table>

@if ($p->objectives)
<h2>Objectifs</h2>
<p>{!! nl2br(e($p->objectives)) !!}</p>
@endif

<h2>Avancement</h2>
<table class="kpi"><tr>
    <td><div class="muted">Avancement physique</div><div class="v">{{ num($progress['physical'], 1) }} %</div></td>
    <td><div class="muted">Consommation du budget</div><div class="v">{{ num($progress['financial'], 1) }} %</div></td>
    <td><div class="muted">Écart</div><div class="v">{{ ($progress['gap'] > 0 ? '+' : '').num($progress['gap'], 1) }} pts</div></td>
    <td><div class="muted">Dépenses de la période</div><div class="v">{{ money($expenses, $p->currency, 'fr') }}</div></td>
</tr></table>

<h2>Budget par lot</h2>
<table>
    <tr><th>Lot</th><th class="r">Budget initial</th><th class="r">Budget révisé</th><th class="r">Réel</th><th class="r">Écart</th></tr>
    @forelse ($variance as $v)
        <tr><td>{{ $v['phase'] }}</td><td class="r">{{ money($v['initial'], $p->currency, 'fr') }}</td><td class="r">{{ money($v['budget'], $p->currency, 'fr') }}</td><td class="r">{{ money($v['spent'], $p->currency, 'fr') }}</td><td class="r {{ $v['variance'] < 0 ? 'alert' : '' }}">{{ money($v['variance'], $p->currency, 'fr') }}</td></tr>
    @empty
        <tr><td colspan="5" class="muted">Aucun budget saisi.</td></tr>
    @endforelse
</table>

<h2>Tâches terminées sur la période</h2>
@forelse ($doneTasks as $t)<div>✓ {{ $t->name }}</div>@empty<p class="muted">Aucune.</p>@endforelse

<h2>Retards</h2>
@forelse ($lateTasks as $t)<div class="alert">{{ $t->name }} : fin prévue le {{ $t->end_date->format('d/m/Y') }}</div>@empty<p class="muted">Aucune tâche en retard.</p>@endforelse

<h2>Jalons</h2>
<table>
    @forelse ($p->milestones as $m)
        <tr><td>{{ $m->name }}</td><td class="r">{{ $m->due_date->format('d/m/Y') }}</td><td class="r {{ $m->isOverdue() ? 'alert' : '' }}">{{ $m->reached_at ? 'Atteint le '.$m->reached_at->format('d/m/Y') : ($m->isOverdue() ? 'En retard' : 'À venir') }}</td></tr>
    @empty
        <tr><td class="muted">Aucun jalon.</td></tr>
    @endforelse
</table>

<h2>Risques élevés</h2>
@forelse ($p->risks->filter->isHigh() as $r)<div><strong>{{ $r->title }}</strong> (criticité {{ $r->score() }}) : {{ $r->response_plan ?: 'plan de réponse à définir' }}</div>@empty<p class="muted">Aucun risque élevé ouvert.</p>@endforelse

<h2>Demandes de modification</h2>
<table>
    @forelse ($p->changeRequests as $c)
        <tr><td>{{ $c->reference }} · {{ $c->title }}</td><td>{{ \App\Models\ProjectChangeRequest::STATUSES[$c->status] ?? $c->status }}</td><td class="r">{{ money($c->cost_impact, $p->currency, 'fr') }} · {{ $c->delay_days }} j</td></tr>
    @empty
        <tr><td class="muted">Aucune.</td></tr>
    @endforelse
</table>
</body>
</html>
