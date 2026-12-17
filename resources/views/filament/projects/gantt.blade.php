<x-filament-panels::page>
    @php
        $g = $this->getGantt();
        $dayW = 28; $labelW = 260; $width = $g['days'] * $dayW;
        $canMove = $this->canMove();
    @endphp
    <p style="font-size:.85rem;opacity:.75">
        Barres rouges : chemin critique. @if ($canMove) Faites glisser une barre pour déplacer la tâche (pas d'un jour) ; les tâches qui en dépendent sont décalées et la date de fin du projet est recalculée. @endif
    </p>
    @if ($g['tasks']->isEmpty())
        <div style="padding:2rem;text-align:center;opacity:.7">Aucune tâche : ajoutez des tâches dans l'onglet « Tâches » de la fiche projet.</div>
    @else
    <div style="overflow-x:auto;border:1px solid rgba(127,127,127,.25);border-radius:12px">
        <div style="min-width:{{ $labelW + $width }}px;position:relative">
            <div style="display:flex;position:sticky;top:0;background:rgba(127,127,127,.08);font-size:.7rem">
                <div style="width:{{ $labelW }}px;flex:none;padding:.4rem .6rem;font-weight:600">Tâche</div>
                @for ($i = 0; $i < $g['days']; $i++)
                    @php $d = $g['start']->copy()->addDays($i); @endphp
                    <div style="width:{{ $dayW }}px;flex:none;text-align:center;padding:.4rem 0;{{ $d->isWeekend() ? 'opacity:.5' : '' }};{{ $d->isMonday() ? 'border-left:1px solid rgba(127,127,127,.3)' : '' }}">
                        {{ $d->isMonday() || $i === 0 ? $d->format('d/m') : $d->format('d') }}
                    </div>
                @endfor
            </div>
            @foreach ($g['tasks'] as $t)
                @php
                    $offset = (int) $g['start']->diffInDays($t->start_date);
                    $len = $t->durationDays();
                    $crit = in_array($t->id, $g['critical'], true);
                    $color = $t->status === 'done' ? '#1A8C44' : ($crit ? '#B42318' : '#0B5E33');
                @endphp
                <div wire:key="g-{{ $t->id }}-{{ $t->start_date->toDateString() }}" style="display:flex;align-items:center;border-top:1px solid rgba(127,127,127,.15);height:2.4rem">
                    <div style="width:{{ $labelW }}px;flex:none;padding:0 .6rem;font-size:.8rem;overflow:hidden;white-space:nowrap;text-overflow:ellipsis" title="{{ $t->name }}">
                        <strong>{{ $t->name }}</strong>
                        <span style="opacity:.65"> · {{ $t->phase?->name }}@if ($t->predecessors->isNotEmpty()) · après {{ $t->predecessors->pluck('name')->implode(', ') }}@endif</span>
                    </div>
                    <div style="position:relative;width:{{ $width }}px;height:100%">
                        @if ($g['today'] >= 0 && $g['today'] < $g['days'])<div style="position:absolute;left:{{ $g['today'] * $dayW }}px;top:0;bottom:0;width:2px;background:#F2A007;opacity:.6"></div>@endif
                        <div
                            x-data="{ dx: 0, x0: null, moving: false }"
                            @if ($canMove)
                                x-on:pointerdown="x0 = $event.clientX; moving = true; $el.setPointerCapture($event.pointerId)"
                                x-on:pointermove="if (moving) dx = Math.round(($event.clientX - x0) / {{ $dayW }}) * {{ $dayW }}"
                                x-on:pointerup="moving = false; if (dx !== 0) { const days = dx / {{ $dayW }}; const d = new Date('{{ $t->start_date->toDateString() }}T00:00:00'); d.setDate(d.getDate() + days); $wire.moveTask({{ $t->id }}, d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0')); } dx = 0"
                            @endif
                            :style="'transform: translateX(' + dx + 'px)'"
                            title="{{ $t->start_date->format('d/m/Y') }} → {{ $t->end_date->format('d/m/Y') }} · {{ $t->progress }} %"
                            style="position:absolute;left:{{ $offset * $dayW + 2 }}px;width:{{ $len * $dayW - 4 }}px;top:.45rem;height:1.5rem;border-radius:6px;background:{{ $color }};color:#fff;font-size:.7rem;padding:0 .4rem;display:flex;align-items:center;overflow:hidden;white-space:nowrap;{{ $canMove ? 'cursor:grab;touch-action:none' : '' }}">
                            <span style="position:absolute;left:0;top:0;bottom:0;width:{{ $t->progress }}%;background:rgba(255,255,255,.22)"></span>
                            <span style="position:relative">{{ $t->progress }} %@if ($t->assignee) · {{ $t->assignee->name }}@endif</span>
                        </div>
                    </div>
                </div>
            @endforeach
            @foreach ($g['milestones'] as $m)
                @php $offset = (int) $g['start']->diffInDays($m->due_date); @endphp
                <div style="display:flex;align-items:center;border-top:1px solid rgba(127,127,127,.15);height:2rem">
                    <div style="width:{{ $labelW }}px;flex:none;padding:0 .6rem;font-size:.8rem">◆ {{ $m->name }} @if ($m->isOverdue())<span style="color:#B42318;font-weight:600">· en retard</span>@endif</div>
                    <div style="position:relative;width:{{ $width }}px;height:100%">
                        <div style="position:absolute;left:{{ $offset * $dayW + $dayW / 2 - 7 }}px;top:.45rem;width:14px;height:14px;transform:rotate(45deg);background:{{ $m->reached_at ? '#1A8C44' : ($m->isOverdue() ? '#B42318' : '#F2A007') }}"></div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endif
</x-filament-panels::page>
