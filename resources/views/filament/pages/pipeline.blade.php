<x-filament-panels::page>
    @php($canMove = auth()->user()->can('crm.manage'))
    <div style="display:grid;grid-template-columns:repeat(6,minmax(220px,1fr));gap:1rem;overflow-x:auto;padding-bottom:.5rem">
        @foreach ($this->getColumns() as $col)
            <section style="background:rgba(127,127,127,.06);border-radius:12px;padding:.75rem;min-height:12rem">
                <header style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:.75rem">
                    <h2 style="font-weight:600">{{ $col['label'] }} <span style="opacity:.6">({{ $col['items']->count() }})</span></h2>
                    @if ($col['total'] > 0)<span style="font-size:.75rem;opacity:.7">{{ money($col['total'], 'USD', 'fr') }}</span>@endif
                </header>
                <div style="display:flex;flex-direction:column;gap:.5rem">
                    @forelse ($col['items'] as $opp)
                        <article wire:key="opp-{{ $opp->id }}" style="background:var(--color-white, #fff);border:1px solid rgba(127,127,127,.2);border-radius:10px;padding:.6rem .7rem" class="dark:bg-gray-900">
                            <a href="{{ \App\Filament\Resources\OpportunityResource::getUrl('edit', ['record' => $opp]) }}" style="font-weight:600;display:block">{{ $opp->title }}</a>
                            <p style="font-size:.8rem;opacity:.75">{{ $opp->client?->name }}</p>
                            <p style="font-size:.8rem;margin-top:.25rem">
                                {{ $opp->amount ? money($opp->amount, $opp->currency, 'fr') : 'Montant à estimer' }} · {{ $opp->probability }} %
                                @if ($opp->expected_close_on) · {{ $opp->expected_close_on->format('d/m/Y') }} @endif
                            </p>
                            @if ($canMove && ! in_array($opp->stage, ['won', 'lost']))
                                <label class="sr-only" for="stage-{{ $opp->id }}">Changer d'étape</label>
                                <select id="stage-{{ $opp->id }}" wire:change="move({{ $opp->id }}, $event.target.value)" style="margin-top:.4rem;width:100%;font-size:.8rem;border-radius:6px;border:1px solid rgba(127,127,127,.3);padding:.2rem .4rem;background:transparent">
                                    @foreach (\App\Models\Opportunity::STAGES as $k => $l)
                                        <option value="{{ $k }}" @selected($k === $opp->stage)>{{ $l }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </article>
                    @empty
                        <p style="font-size:.8rem;opacity:.6">Aucune opportunité.</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
