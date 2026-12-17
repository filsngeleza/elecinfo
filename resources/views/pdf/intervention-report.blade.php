<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 18mm 18mm 22mm 18mm; }
    body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 9pt; color: #0C1E26; line-height: 1.4; }
    h1 { font-size: 16pt; color: #0B5E33; margin: 0; }
    h2 { font-size: 10.5pt; color: #0B5E33; margin: 14px 0 6px; border-bottom: 1px solid #D5DDD8; padding-bottom: 3px; }
    .muted { color: #5E6B73; }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 4px 5px; vertical-align: top; }
    th { background: #0B5E33; color: #fff; text-align: left; font-size: 8pt; }
    .lines td { border-bottom: 1px solid #E3E8E5; }
    .r { text-align: right; }
    .photo { width: 31%; display: inline-block; margin: 0 1% 6px 0; }
    .photo img { width: 100%; border-radius: 4px; }
    .footer { position: fixed; bottom: -14mm; left: 0; right: 0; font-size: 7pt; color: #5E6B73; text-align: center; border-top: 1px solid #1A8C44; padding-top: 4px; }
</style>
</head>
<body>
<div class="footer">ELECINFO · {{ $company['address'] }}, {{ $company['city'] }} · {{ implode(' · ', $company['phones']) }} · RCCM {{ $company['rccm'] ?: '—' }}</div>
<table><tr><td><img src="{{ $logo }}" style="height:34px"></td><td class="r"><h1>Rapport d'intervention</h1><span class="muted">{{ $t->reference }} · {{ now(config('elecinfo.timezone'))->format('d/m/Y') }}</span></td></tr></table>

<h2>Intervention</h2>
<table>
    <tr><td class="muted" style="width:22%">Client</td><td>{{ $t->client?->name }}</td><td class="muted" style="width:18%">Type</td><td>{{ ucfirst($t->type) }} · {{ domain_label($t->domain, true, 'fr') }}</td></tr>
    <tr><td class="muted">Site</td><td>{{ $t->site?->name ? $t->site->name.', ' : '' }}{{ $t->site?->address ?? $t->site_address }} {{ $t->site?->commune ?? $t->commune }}</td><td class="muted">Date prévue</td><td>{{ $t->scheduled_at?->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i') ?? '—' }}</td></tr>
    <tr><td class="muted">Objet</td><td colspan="3">{{ $t->title }}</td></tr>
    @if ($t->equipment)<tr><td class="muted">Équipement</td><td colspan="3">{{ $t->equipment }}</td></tr>@endif
    <tr><td class="muted">Technicien(s)</td><td colspan="3">{{ $t->technicians->pluck('name')->implode(', ') ?: '—' }}</td></tr>
</table>

<h2>Demande</h2>
<p>{!! nl2br(e($t->description)) !!}</p>

<h2>Travaux réalisés</h2>
<p>{!! nl2br(e($t->report_notes ?: $t->resolution ?: '—')) !!}</p>

<h2>Matériel utilisé</h2>
<table class="lines">
    <tr><th>Désignation</th><th class="r">Quantité</th><th>État</th></tr>
    @forelse ($t->usedMaterials as $m)
        <tr><td>{{ $m->description }}</td><td class="r">{{ num($m->quantity, fmod((float) $m->quantity, 1) ? 2 : 0) }} {{ $m->unit }}</td><td>{{ \App\Models\TicketMaterial::STATUSES[$m->status] ?? $m->status }}</td></tr>
    @empty
        <tr><td colspan="3" class="muted">Aucun matériel déclaré.</td></tr>
    @endforelse
</table>

<h2>Temps passé</h2>
<p>{{ intdiv($minutes, 60) }} h {{ str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) }} min</p>

@if ($photos->isNotEmpty())
<h2>Photos</h2>
@foreach ($photos as $p)<div class="photo"><img src="{{ $p }}"></div>@endforeach
@endif

<h2>Validation du client</h2>
@if ($t->signed_at)
    <p>Signé par <strong>{{ $t->signed_by_name }}</strong> le {{ $t->signed_at->timezone(config('elecinfo.timezone'))->format('d/m/Y à H:i') }}.</p>
    @if ($signature)<img src="{{ $signature }}" style="height:70px;border-bottom:1px solid #999">@endif
@else
    <p class="muted">Non signé.</p>
@endif
</body>
</html>
