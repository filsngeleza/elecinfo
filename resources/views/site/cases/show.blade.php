@php $isProject = $cs->kind === 'projet'; @endphp
@extends('layouts.site', ['title' => $cs->tr('seo_title') ?: $cs->tr('title'), 'description' => $cs->tr('seo_description') ?: $cs->tr('summary'), 'ogImage' => $cs->image?->url(1200), 'noindex' => (bool) $cs->is_demo])

@section('content')
    @include('site.partials.page-hero', ['heading' => $cs->tr('title'), 'eyebrow' => domain_label($cs->domain), 'intro' => $cs->tr('summary'), 'crumbs' => [[$isProject ? __('Projets') : __('Réalisations'), lroute($isProject ? 'projects.index' : 'realisations.index')], [$cs->tr('title'), null]]])
    <article class="wrap grid gap-12 py-14 lg:grid-cols-12">
        <div class="lg:col-span-8">
            @if ($cs->is_demo)<x-demo-badge long class="mb-8" />@endif
            @if ($cs->image)<img src="{{ $cs->image->url(1280) }}" srcset="{{ $cs->image->srcset() }}" sizes="(min-width: 1024px) 800px, 100vw" alt="{{ $cs->image->tr('alt') }}" class="mb-10 w-full rounded-lg">@endif
            @foreach (['context' => __('Contexte'), 'solution' => __('Solution mise en œuvre'), 'results' => __('Résultats')] as $f => $h)
                @if ($cs->tr($f))<h2 class="mt-10 text-2xl font-bold first:mt-0">{{ $h }}</h2><div class="prose-ei mt-3">{!! \App\Support\Html::clean($cs->tr($f)) !!}</div>@endif
            @endforeach
        </div>
        <aside class="lg:col-span-4">
            <dl class="card divide-y divide-line">
                @if ($cs->client_display_name)<div class="p-5"><dt class="text-sm text-steel">{{ __('Client') }}</dt><dd class="mt-1 font-semibold">{{ $cs->client_display_name }}</dd></div>@endif
                @if ($cs->location)<div class="p-5"><dt class="text-sm text-steel">{{ __('Lieu') }}</dt><dd class="mt-1 font-semibold">{{ $cs->location }}</dd></div>@endif
                <div class="p-5"><dt class="text-sm text-steel">{{ __('Domaine') }}</dt><dd class="mt-1 font-semibold">{{ domain_label($cs->domain) }}</dd></div>
                @if ($cs->completed_on)<div class="p-5"><dt class="text-sm text-steel">{{ $isProject ? __('Livraison prévue') : __('Date') }}</dt><dd class="mt-1 font-semibold">{{ $cs->completed_on->translatedFormat('F Y') }}</dd></div>@endif
            </dl>
            <a href="{{ lroute('quote.create', ['domaine' => $cs->domain]) }}" class="btn-primary mt-5 w-full">{{ __('Un projet similaire ?') }}</a>
        </aside>
    </article>
@endsection
