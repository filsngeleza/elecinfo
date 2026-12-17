<table style="width:100%;font-size:.85rem">
    <thead><tr style="text-align:left;opacity:.7"><th>Date</th><th>Avant</th><th>Après</th><th>Motif</th><th>Par</th></tr></thead>
    <tbody>
        @foreach ($line->revisions()->with('user')->get() as $r)
            <tr style="border-top:1px solid rgba(127,127,127,.15)">
                <td style="padding:.3rem 0">{{ $r->created_at?->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i') }}</td>
                <td>{{ money($r->old_amount, $currency, 'fr') }}</td>
                <td>{{ money($r->new_amount, $currency, 'fr') }}</td>
                <td>{{ $r->reason }}</td>
                <td>{{ $r->user?->name ?? '—' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
