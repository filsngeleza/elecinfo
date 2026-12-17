@extends('portal.layout')
@section('portal')
    @if (! $client)
        @include('site.partials.empty', ['icon' => 'user', 'title' => __('Votre espace est prêt'), 'text' => __('Vos demandes apparaîtront ici dès votre première demande de devis ou d\'intervention.')])
    @endif
    <div class="grid gap-4 sm:grid-cols-3">
        <a href="{{ lroute('quote.create') }}" class="card card-hover flex items-center gap-4 p-5 no-underline"><span class="flex size-11 items-center justify-center rounded-md bg-deep/8 text-energy"><x-lucide name="file-text" class="size-5" /></span><span class="font-semibold text-navy">{{ __('Demander un devis') }}</span></a>
        <a href="{{ lroute('intervention.create') }}" class="card card-hover flex items-center gap-4 p-5 no-underline"><span class="flex size-11 items-center justify-center rounded-md bg-signal/15 text-[#8A5A00]"><x-lucide name="wrench" class="size-5" /></span><span class="font-semibold text-navy">{{ __('Signaler une panne') }}</span></a>
        <a href="{{ lroute('simulator') }}" class="card card-hover flex items-center gap-4 p-5 no-underline"><span class="flex size-11 items-center justify-center rounded-md bg-lime/25 text-navy"><x-lucide name="sun" class="size-5" /></span><span class="font-semibold text-navy">{{ __('Simulateur solaire') }}</span></a>
    </div>

    @foreach ([
        ['title' => __('Mes devis'), 'items' => $quotes, 'empty' => __('Aucun devis pour le moment.'), 'row' => fn ($q) => [lroute('portal.quote', $q), $q->displayNumber().' · '.$q->title, money($q->total, $q->currency), $q->status, false]],
        ['title' => __('Mes interventions'), 'items' => $tickets, 'empty' => __('Aucune intervention.'), 'row' => fn ($t) => [lroute('portal.ticket', $t), $t->reference.' · '.$t->title, $t->scheduled_at ? __('Prévue le :d', ['d' => $t->scheduled_at->timezone(config('elecinfo.timezone'))->format('d/m/Y H:i')]) : $t->created_at->format('d/m/Y'), $t->status, true]],
        ['title' => __('Mes demandes de devis'), 'items' => $requests, 'empty' => __('Aucune demande.'), 'row' => fn ($r) => [lroute('portal.request', $r), $r->reference.' · '.domain_label($r->domain, true), $r->created_at->format('d/m/Y'), $r->status, false]],
    ] as $section)
        <section class="mt-10">
            <h2 class="text-xl font-bold">{{ $section['title'] }}</h2>
            @if ($section['items']->isEmpty())
                <p class="mt-3 text-[15px] text-steel">{{ $section['empty'] }}</p>
            @else
                <ul class="mt-4 divide-y divide-line rounded-lg border border-line">
                    @foreach ($section['items'] as $it)
                        @php [$url, $label, $meta, $s, $isTicket] = $section['row']($it); @endphp
                        <li><a href="{{ $url }}" class="flex flex-col gap-1 p-4 no-underline hover:bg-mist sm:flex-row sm:items-center sm:justify-between"><span class="font-semibold text-navy">{{ $label }}</span><span class="flex items-center gap-3 text-sm text-steel">{{ $meta }} @include('portal.status', ['s' => $s, 'ticket' => $isTicket])</span></a></li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endforeach

    <section class="mt-10">
        <h2 class="text-xl font-bold">{{ __('Mes documents') }}</h2>
        @if ($documents->isEmpty())
            <p class="mt-3 text-[15px] text-steel">{{ __('Aucun document partagé pour le moment.') }}</p>
        @else
            <ul class="mt-4 divide-y divide-line rounded-lg border border-line">
                @foreach ($documents as $doc)
                    <li><a href="{{ route('documents.download', $doc) }}" class="flex flex-col gap-1 p-4 no-underline hover:bg-mist sm:flex-row sm:items-center sm:justify-between"><span class="flex items-center gap-2 font-semibold text-navy"><x-lucide name="file-text" class="size-4" />{{ $doc->title }}</span><span class="text-sm text-steel">{{ __(\App\Models\Document::CATEGORIES[$doc->category] ?? $doc->category) }} · {{ $doc->updated_at->format('d/m/Y') }}</span></a></li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
