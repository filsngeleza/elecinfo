<x-filament-panels::page>
    @php $canMove = $this->canMove(); @endphp
    <div style="display:grid;grid-template-columns:repeat(4,minmax(230px,1fr));gap:1rem;overflow-x:auto" x-data="{ dragging: null }">
        @foreach ($this->getColumns() as $col)
            <section
                @if ($canMove)
                    x-on:dragover.prevent
                    x-on:drop.prevent="if (dragging) { $wire.setStatus(dragging, '{{ $col['key'] }}'); dragging = null }"
                @endif
                style="background:rgba(127,127,127,.06);border-radius:12px;padding:.75rem;min-height:14rem">
                <h2 style="font-weight:600;margin-bottom:.75rem">{{ $col['label'] }} <span style="opacity:.6">({{ $col['items']->count() }})</span></h2>
                <div style="display:flex;flex-direction:column;gap:.5rem">
                    @forelse ($col['items'] as $t)
                        <article wire:key="k-{{ $t->id }}-{{ $t->status }}"
                            @if ($canMove) draggable="true" x-on:dragstart="dragging = {{ $t->id }}" @endif
                            style="background:var(--color-white,#fff);border:1px solid rgba(127,127,127,.2);border-radius:10px;padding:.6rem .7rem;{{ $canMove ? 'cursor:grab' : '' }}" class="dark:bg-gray-900">
                            <p style="font-weight:600">{{ $t->name }}</p>
                            <p style="font-size:.78rem;opacity:.75">{{ $t->phase?->name }} · {{ $t->start_date->format('d/m') }} → {{ $t->end_date->format('d/m') }}</p>
                            <p style="font-size:.78rem">{{ $t->assignee?->name ?? 'Non affectée' }} · {{ $t->progress }} %
                                @if ($t->isLate())<span style="color:#B42318;font-weight:600"> · en retard</span>@endif</p>
                            @if ($canMove)
                                <label class="sr-only" for="st-{{ $t->id }}">Changer le statut</label>
                                <select id="st-{{ $t->id }}" style="margin-top:.35rem;font-size:.75rem;border-radius:6px;width:100%" x-on:change="$wire.setStatus({{ $t->id }}, $event.target.value)">
                                    @foreach (\App\Models\ProjectTask::STATUSES as $k => $l)<option value="{{ $k }}" @selected($k === $t->status)>{{ $l }}</option>@endforeach
                                </select>
                            @endif
                        </article>
                    @empty
                        <p style="font-size:.8rem;opacity:.6">Aucune tâche.</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
