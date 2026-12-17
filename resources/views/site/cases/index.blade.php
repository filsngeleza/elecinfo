@php $isProject = $kind === 'projet'; $label = $isProject ? __('Nos projets') : __('Nos réalisations'); $route = $isProject ? 'projects.index' : 'realisations.index'; @endphp
@extends('layouts.site', ['title' => $isProject ? __('Projets en cours à Kinshasa') : __('Réalisations électriques et solaires à Kinshasa'), 'description' => $isProject ? __('Projets en cours chez ELECINFO à Kinshasa en électricité, solaire et informatique : objectifs, étapes et avancement, publiés avec l\'accord des clients.') : __('Installations électriques, solaires et informatiques réalisées par ELECINFO à Kinshasa : besoin du client, solution posée et résultat, publiés avec son accord.')])

@section('content')
    @include('site.partials.page-hero', ['heading' => $label, 'intro' => $isProject ? __('Les chantiers en cours, présentés avec l\'accord des maîtres d\'ouvrage.') : __('Chaque réalisation est publiée avec l\'accord écrit du client concerné.'), 'crumbs' => [[$label, null]]])
    <section class="wrap py-14">
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('Filtrer par domaine') }}">
            <a href="{{ lroute($route) }}" class="inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-semibold no-underline {{ ! $domain ? 'border-deep bg-deep text-white' : 'border-line text-navy hover:border-deep' }}">{{ __('Tous') }}</a>
            @foreach (config('elecinfo.domains') as $key => $d)
                @continue($key === 'commerce')
                <a href="{{ lroute($route, ['domaine' => $key]) }}" class="inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-semibold no-underline {{ $domain === $key ? 'border-deep bg-deep text-white' : 'border-line text-navy hover:border-deep' }}">{{ domain_label($key, true) }}</a>
            @endforeach
        </nav>
        <div class="mt-10">
            @if ($items->isEmpty())
                @include('site.partials.empty', ['icon' => 'hard-hat', 'title' => __('Bientôt nos premières études de cas'), 'text' => __('Nous publions nos chantiers uniquement avec l\'accord écrit de nos clients. Les premières études de cas sont en préparation.'), 'action' => '<a class="btn-primary" href="'.lroute('quote.create').'">'.e(__('Parlez-nous de votre projet')).'</a>'])
            @else
                <div class="grid gap-6 md:grid-cols-2 lg:grid-cols-3">@foreach ($items as $cs) @include('site.partials.case-card', ['cs' => $cs]) @endforeach</div>
                <div class="mt-10">{{ $items->links() }}</div>
            @endif
        </div>
    </section>
@endsection
