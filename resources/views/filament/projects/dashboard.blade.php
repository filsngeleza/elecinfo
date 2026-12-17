@php
    $p = $getRecord();
    $svc = app(\App\Services\ProjectService::class);
    $prog = $svc->progress($p);
    $variance = $svc->varianceByPhase($p);
    $risks = $p->risks()->get()->filter->isHigh();
    $overdue = $p->milestones()->get()->filter->isOverdue();
    $late = $p->tasks()->get()->filter->isLate();
    $overloads = $svc->overloads($p);
    $reserves = $svc->openReserves($p);
    $canBudget = auth()->user()->can('projects.budget') || auth()->user()->can('projects.view_all');
    $card = 'border:1px solid rgba(127,127,127,.2);border-radius:12px;padding:.9rem 1rem';
    $bar = fn ($v, $c) => '<div style="height:10px;border-radius:5px;background:rgba(127,127,127,.15);overflow:hidden"><div style="height:100%;width:'.min(100, max(0, $v)).'%;background:'.$c.'"></div></div>';
@endphp
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:1rem">
    <div style="{{ $card }}">
        <p style="font-size:.8rem;opacity:.7">Avancement physique</p>
        <p style="font-size:1.6rem;font-weight:700">{{ num($prog['physical'], 1) }} %</p>
        {!! $bar($prog['physical'], '#1A8C44') !!}
        @if ($canBudget)
            <p style="font-size:.8rem;opacity:.7;margin-top:.7rem">Consommation du budget</p>
            <p style="font-size:1.6rem;font-weight:700">{{ num($prog['financial'], 1) }} %</p>
            {!! $bar($prog['financial'], $prog['financial'] > 100 ? '#B42318' : '#0B5E33') !!}
            <p style="font-size:.8rem;margin-top:.5rem;{{ $prog['gap'] > 10 ? 'color:#B42318;font-weight:600' : 'opacity:.75' }}">
                Écart : {{ ($prog['gap'] > 0 ? '+' : '').num($prog['gap'], 1) }} points
                {{ $prog['gap'] > 10 ? '(le budget se consomme plus vite que les travaux n\'avancent)' : '' }}
            </p>
        @endif
    </div>
    <div style="{{ $card }}">
        <p style="font-weight:600;margin-bottom:.4rem">Alertes</p>
        <ul style="font-size:.85rem;display:flex;flex-direction:column;gap:.3rem">
            @foreach ($late as $t)<li style="color:#B42318">Tâche en retard : {{ $t->name }} (fin prévue {{ $t->end_date->format('d/m') }})</li>@endforeach
            @foreach ($overdue as $m)<li style="color:#B42318">Jalon dépassé : {{ $m->name }} ({{ $m->due_date->format('d/m') }})</li>@endforeach
            @foreach ($overloads as $o)<li style="color:#B26A00">Surcharge : {{ $o['user']->name }} à {{ $o['allocation'] }} % à partir du {{ \Illuminate\Support\Carbon::parse($o['date'])->format('d/m') }}</li>@endforeach
            @if ($reserves)<li style="color:#B26A00">{{ $reserves }} réserve(s) de réception à lever</li>@endif
            @if ($late->isEmpty() && $overdue->isEmpty() && $overloads->isEmpty() && ! $reserves)<li style="opacity:.7">Aucune alerte.</li>@endif
        </ul>
    </div>
    <div style="{{ $card }}">
        <p style="font-weight:600;margin-bottom:.4rem">Risques élevés</p>
        <ul style="font-size:.85rem;display:flex;flex-direction:column;gap:.3rem">
            @forelse ($risks as $r)
                <li><strong>{{ $r->title }}</strong> · criticité {{ $r->score() }}/25<br><span style="opacity:.75">{{ $r->response_plan ?: 'Plan de réponse à définir' }}</span></li>
            @empty
                <li style="opacity:.7">Aucun risque élevé ouvert.</li>
            @endforelse
        </ul>
    </div>
</div>
@if ($canBudget && $variance->isNotEmpty())
    <div style="{{ $card }};margin-top:1rem;overflow-x:auto">
        <p style="font-weight:600;margin-bottom:.4rem">Budget et réel par lot</p>
        <table style="width:100%;font-size:.85rem">
            <thead><tr style="text-align:left;opacity:.7"><th>Lot</th><th style="text-align:right">Initial</th><th style="text-align:right">Révisé</th><th style="text-align:right">Réel</th><th style="text-align:right">Écart</th></tr></thead>
            <tbody>
                @foreach ($variance as $v)
                    <tr style="border-top:1px solid rgba(127,127,127,.15)">
                        <td style="padding:.3rem 0">{{ $v['phase'] }}</td>
                        <td style="text-align:right">{{ money($v['initial'], $p->currency, 'fr') }}</td>
                        <td style="text-align:right">{{ money($v['budget'], $p->currency, 'fr') }}</td>
                        <td style="text-align:right">{{ money($v['spent'], $p->currency, 'fr') }}</td>
                        <td style="text-align:right;{{ $v['variance'] < 0 ? 'color:#B42318;font-weight:600' : '' }}">{{ money($v['variance'], $p->currency, 'fr') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@php $roots = $p->phases()->whereNull('parent_id')->with('children.children', 'tasks', 'children.tasks')->get(); @endphp
@if ($roots->isNotEmpty())
    <div style="{{ $card }};margin-top:1rem">
        <p style="font-weight:600;margin-bottom:.4rem">Structure (WBS)</p>
        <ul style="font-size:.85rem">
            @foreach ($roots as $i => $ph)
                <li style="margin-top:.25rem"><strong>{{ $i + 1 }}. {{ $ph->name }}</strong> <span style="opacity:.6">({{ $ph->tasks->count() }} tâche(s))</span>
                    @if ($ph->children->isNotEmpty())
                        <ul style="padding-left:1.2rem">
                            @foreach ($ph->children as $j => $c)
                                <li>{{ $i + 1 }}.{{ $j + 1 }} {{ $c->name }} <span style="opacity:.6">({{ $c->tasks->count() }})</span>
                                    @if ($c->children->isNotEmpty())<ul style="padding-left:1.2rem">@foreach ($c->children as $k => $cc)<li>{{ $i + 1 }}.{{ $j + 1 }}.{{ $k + 1 }} {{ $cc->name }}</li>@endforeach</ul>@endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif
