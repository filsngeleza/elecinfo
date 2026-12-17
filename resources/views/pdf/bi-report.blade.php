<!DOCTYPE html>
<html lang="fr">
<head><meta charset="utf-8">@include('pdf._finance-style')
<style>.bi td, .bi th { padding: 4px 6px; border-bottom: 1px solid #dde3e0; font-size: 8.5pt; } .bi th { text-align: left; background: #eef4f0; } .bi td.n { text-align: right; white-space: nowrap; } h2 { font-size: 11pt; margin: 18px 0 6px; }</style>
</head>
<body>
    <table class="head" width="100%">
        <tr>
            <td width="55%"><img src="{{ $logo }}" style="height: 54px;" alt="ELECINFO"></td>
            <td width="45%" style="text-align: right;">
                <h1>TABLEAU DE BORD DIRECTION</h1>
                <div>Période du {{ \Illuminate\Support\Carbon::parse($filters['from'])->format('d/m/Y') }} au {{ \Illuminate\Support\Carbon::parse($filters['to'])->format('d/m/Y') }}</div>
                <div class="muted">Domaine : {{ $filters['domain'] ? (config('elecinfo.domains.'.$filters['domain'].'.fr') ?? \App\Models\Project::TYPES[$filters['domain']] ?? $filters['domain']) : 'tous' }} · Devise : {{ $filters['currency'] ?? 'toutes' }}</div>
            </td>
        </tr>
    </table>
    <p class="muted">Montants non convertis : chaque devise a ses propres totaux. Édité le {{ now(config('elecinfo.timezone'))->format('d/m/Y H:i') }}.</p>

    @foreach ($tables as $key => [$headers, $rows])
        <h2>{{ $titles[$key] ?? $key }}</h2>
        @if (count($rows))
            <table class="bi" width="100%" cellspacing="0">
                <thead><tr>@foreach ($headers as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($rows as $r)<tr>@foreach (array_values($r) as $v)<td class="{{ is_int($v) || is_float($v) ? 'n' : '' }}">{{ is_float($v) ? number_format($v, 2, ',', ' ') : ($v ?? '–') }}</td>@endforeach</tr>@endforeach</tbody>
            </table>
        @else
            <p class="muted">Aucune donnée sur la période.</p>
        @endif
    @endforeach
</body>
</html>
