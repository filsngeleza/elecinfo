<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0B5E33">
    <title>{{ $eq->code }} · {{ $eq->name }} · ELECINFO</title>
    <link rel="icon" href="/icons/favicon.svg" type="image/svg+xml">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-mist text-navy antialiased">
@php($tz = config('elecinfo.timezone'))
<div class="mx-auto min-h-screen max-w-xl pb-12">
    <header class="bg-deep px-4 py-3 text-white shadow">
        <p class="text-[13px] opacity-80">Fiche équipement · {{ $eq->code }}</p>
        <h1 class="font-display text-xl font-bold">{{ $eq->name }}</h1>
        <p class="text-[14px] opacity-90">{{ \App\Models\Equipment::TYPES[$eq->type] ?? $eq->type }} · {{ \App\Models\Equipment::STATUSES[$eq->status] }}</p>
    </header>

    <main class="space-y-4 p-4 text-[15px]">
        <section class="card p-4">
            <h2 class="font-semibold">Client et emplacement</h2>
            <p class="mt-1">{{ $eq->client->name }}</p>
            <p class="text-steel">{{ $eq->site->name }}@if ($eq->site->address) · {{ $eq->site->address }}@endif @if ($eq->site->commune) ({{ $eq->site->commune }})@endif</p>
            @if ($eq->location)<p class="text-steel">Emplacement : {{ $eq->location }}</p>@endif
            @if ($eq->site->access_notes)<p class="mt-2 rounded bg-mist p-2 text-[14px]">Accès : {{ $eq->site->access_notes }}</p>@endif
        </section>

        <section class="card p-4">
            <h2 class="font-semibold">Caractéristiques</h2>
            <dl class="mt-1 grid grid-cols-2 gap-x-3 gap-y-1 text-[14px]">
                <dt class="text-steel">Marque / modèle</dt><dd>{{ trim($eq->brand.' '.$eq->model) ?: '—' }}</dd>
                <dt class="text-steel">N° de série</dt><dd>{{ $eq->serial_number ?: '—' }}</dd>
                <dt class="text-steel">Installé le</dt><dd>{{ $eq->installed_on?->format('d/m/Y') ?? '—' }}</dd>
                <dt class="text-steel">Garantie fabricant</dt><dd>{{ $eq->manufacturer_warranty_until?->format('d/m/Y') ?? '—' }}</dd>
                <dt class="text-steel">Garantie ELECINFO</dt><dd>{{ $eq->elecinfo_warranty_until?->format('d/m/Y') ?? '—' }}</dd>
            </dl>
            @if ($eq->specifications)<p class="mt-2 whitespace-pre-line text-[14px]">{{ $eq->specifications }}</p>@endif
        </section>

        <section class="card p-4">
            <h2 class="font-semibold">Contrat et SLA</h2>
            @if ($c = $eq->activeContract())
                <p class="mt-1">{{ $c->reference }} · {{ $c->title }}</p>
                <p class="text-steel">{{ $c->slaSummary() }} · visites {{ mb_strtolower(\App\Models\MaintenanceContract::FREQUENCIES[$c->visit_frequency]) }}</p>
            @else
                <p class="mt-1 text-steel">Aucun contrat en vigueur : délais standard selon la priorité.</p>
            @endif
        </section>

        <section class="card p-4">
            <h2 class="font-semibold">Interventions en cours</h2>
            @forelse ($open as $t)
                <p class="mt-1">{{ $t->reference }} · {{ \App\Models\Ticket::STATUSES[$t->status] }} · {{ $t->title }}</p>
            @empty
                <p class="mt-1 text-steel">Aucune.</p>
            @endforelse
        </section>

        <section class="card p-4">
            <h2 class="font-semibold">Dernières pannes</h2>
            @forelse ($eq->failures as $f)
                <p class="mt-1">{{ $f->failed_at->timezone($tz)->format('d/m/Y') }} · {{ \App\Models\EquipmentFailure::CAUSES[$f->cause] ?? 'Cause non renseignée' }} · {{ $f->restored_at ? 'réparée le '.$f->restored_at->timezone($tz)->format('d/m/Y') : 'en cours' }}</p>
            @empty
                <p class="mt-1 text-steel">Aucune panne enregistrée.</p>
            @endforelse
        </section>

        @if ($eq->planStates->isNotEmpty() || $eq->parts->isNotEmpty())
            <section class="card p-4">
                <h2 class="font-semibold">Maintenance préventive et pièces</h2>
                @foreach ($eq->planStates as $s)<p class="mt-1">{{ $s->plan->name }} : prochaine visite le {{ $s->next_due_on->format('d/m/Y') }}</p>@endforeach
                @foreach ($eq->parts as $p)<p class="mt-1 text-steel">Pièce : {{ $p->name }}@if ($p->reference) ({{ $p->reference }})@endif × {{ num((float) $p->quantity, fmod((float) $p->quantity, 1) ? 2 : 0) }}</p>@endforeach
            </section>
        @endif

        <div class="flex gap-3">
            @if (auth()->user()->can('tickets.update_status') && auth()->user()->hasRole('technicien'))<a href="{{ route('tech.app') }}" class="btn-secondary flex-1">Portail technicien</a>@endif
            @if (auth()->user()->can('gmao.manage'))<a href="{{ \App\Filament\Resources\EquipmentResource::getUrl('view', ['record' => $eq], panel: 'admin') }}" class="btn-primary flex-1">Ouvrir dans le back-office</a>@endif
        </div>
    </main>
</div>
</body>
</html>
