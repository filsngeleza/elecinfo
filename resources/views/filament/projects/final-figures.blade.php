@php $f = $getRecord()->final_figures ?? []; $c = $f['currency'] ?? 'USD'; @endphp
<dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.75rem;font-size:.85rem">
    @foreach (['contract_amount' => 'Montant vendu', 'budget_initial' => 'Budget initial', 'budget_final' => 'Budget final', 'spent' => 'Dépenses réelles', 'margin' => 'Marge (vendu − réel)'] as $k => $l)
        <div><dt style="opacity:.7">{{ $l }}</dt><dd style="font-weight:700">{{ money($f[$k] ?? 0, $c, 'fr') }}</dd></div>
    @endforeach
    <div><dt style="opacity:.7">Fin de référence / réelle</dt><dd style="font-weight:700">{{ $f['baseline_end_date'] ?? '—' }} / {{ $f['end_date'] ?? '—' }}</dd></div>
</dl>
