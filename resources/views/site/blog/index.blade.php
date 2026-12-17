@extends('layouts.site', ['title' => __('Conseils électricité, solaire et informatique'), 'description' => __('Conseils pratiques pour l\'électricité, l\'énergie solaire et l\'informatique à la maison et en entreprise, et actualités d\'ELECINFO à Kinshasa.')])

@section('content')
    @include('site.partials.page-hero', ['heading' => __('Actualités et conseils'), 'intro' => __('Des conseils concrets pour bien choisir et bien entretenir vos installations.'), 'crumbs' => [[__('Actualités'), null]]])
    <section class="wrap py-14">
        @if ($categories->isNotEmpty())
            <nav class="mb-10 flex flex-wrap gap-2" aria-label="{{ __('Catégories') }}">
                <a href="{{ lroute('blog.index') }}" class="inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-semibold no-underline {{ ! $category ? 'border-deep bg-deep text-white' : 'border-line text-navy' }}">{{ __('Tous') }}</a>
                @foreach ($categories as $c)
                    <a href="{{ lroute('blog.index', ['categorie' => $c->slugFor()]) }}" class="inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-semibold no-underline {{ $category?->id === $c->id ? 'border-deep bg-deep text-white' : 'border-line text-navy' }}">{{ $c->tr('name') }}</a>
                @endforeach
            </nav>
        @endif
        @if ($posts->isEmpty())
            @include('site.partials.empty', ['icon' => 'newspaper', 'title' => __('Premiers articles en préparation'), 'text' => __('Inscrivez-vous à la lettre d\'information en bas de page pour être prévenu de leur publication.')])
        @else
            <div class="grid gap-6 md:grid-cols-2 lg:grid-cols-3">@foreach ($posts as $post) @include('site.partials.post-card', ['post' => $post]) @endforeach</div>
            <div class="mt-10">{{ $posts->links() }}</div>
        @endif
    </section>
@endsection
