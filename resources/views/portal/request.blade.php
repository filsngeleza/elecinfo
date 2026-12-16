@extends('portal.layout', ['title' => $qr->reference])
@section('portal')
    <a href="{{ lroute('portal.dashboard') }}" class="text-sm no-underline">← {{ __('Tableau de bord') }}</a>
    <div class="mt-4 flex flex-wrap items-center gap-3"><h1 class="h-section">{{ __('Demande :ref', ['ref' => $qr->reference]) }}</h1>@include('portal.status', ['s' => $qr->status])</div>
    <p class="mt-2 text-steel">{{ domain_label($qr->domain) }} · {{ $qr->created_at->format('d/m/Y') }}</p>
    <div class="mt-8 grid gap-8 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <h2 class="text-lg font-bold">{{ __('Description') }}</h2>
            <p class="mt-2 whitespace-pre-line text-[15px]">{{ $qr->description }}</p>
            @if ($answers = \App\Support\QuoteForm::describe($qr->domain, $qr->answers ?? []))
                <dl class="mt-6 divide-y divide-line border-y border-line text-[15px]">@foreach ($answers as $k => $v)<div class="flex justify-between gap-4 py-2.5"><dt class="text-steel">{{ $k }}</dt><dd class="text-right font-medium">{{ $v }}</dd></div>@endforeach</dl>
            @endif
        </div>
        <aside class="space-y-4">
            @if ($qr->visit_at)<div class="card p-5"><p class="text-sm text-steel">{{ __('Visite technique') }}</p><p class="mt-1 font-semibold">{{ $qr->visit_at->timezone(config('elecinfo.timezone'))->translatedFormat('l j F Y, H:i') }}</p></div>@endif
            @if ($qr->attachments->isNotEmpty())
                <div class="card p-5"><p class="font-semibold">{{ __('Fichiers joints') }}</p><ul class="mt-2 space-y-1 text-sm">@foreach ($qr->attachments as $a)<li><a href="{{ route('attachments.show', $a) }}" class="inline-flex items-center gap-1.5"><x-lucide name="file-text" class="size-4" />{{ $a->original_name }}</a> <span class="text-steel">({{ $a->humanSize() }})</span></li>@endforeach</ul></div>
            @endif
        </aside>
    </div>
@endsection
