@extends('layouts.site', ['title' => __('Matériel et équipements'), 'description' => __('Panneaux solaires, batteries, onduleurs, matériel électrique, informatique et électronique, fournis et installés par ELECINFO à Kinshasa.')])

@section('content')
    @include('site.partials.page-hero', ['heading' => __('Matériel et équipements'), 'intro' => __('Matériel solaire, électrique, informatique et électronique, fourni seul ou avec installation. Demandez un prix : nous vous conseillons le bon équipement pour votre usage.'), 'crumbs' => [[__('Matériel'), null]]])

    <section class="wrap py-12">
        <form method="get" class="flex flex-col gap-3 sm:flex-row sm:items-center" role="search">
            <label for="q" class="sr-only">{{ __('Rechercher') }}</label>
            <div class="relative flex-1"><x-lucide name="search" class="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-steel" /><input id="q" name="q" value="{{ $q }}" class="input pl-10" placeholder="{{ __('Rechercher un produit, une marque, une référence') }}"></div>
            @if ($category)<input type="hidden" name="categorie" value="{{ $category }}">@endif
            <button class="btn-primary" type="submit">{{ __('Rechercher') }}</button>
        </form>
        <nav class="mt-6 flex flex-wrap gap-2" aria-label="{{ __('Catégories') }}">
            <a href="{{ lroute('shop.index', array_filter(['q' => $q])) }}" class="inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-semibold no-underline {{ ! $category ? 'border-deep bg-deep text-white' : 'border-line text-navy' }}">{{ __('Tout') }}</a>
            @foreach (\App\Http\Controllers\Site\CatalogController::categoryLabels() as $k => $l)
                <a href="{{ lroute('shop.index', array_filter(['categorie' => $k, 'q' => $q])) }}" class="inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-semibold no-underline {{ $category === $k ? 'border-deep bg-deep text-white' : 'border-line text-navy' }}">{{ $l }}</a>
            @endforeach
        </nav>

        <div class="mt-10">
            @if ($products->isEmpty())
                @include('site.partials.empty', ['icon' => 'package', 'title' => $q || $category ? __('Aucun produit ne correspond à votre recherche') : __('Catalogue en cours de mise en ligne'), 'text' => __('Décrivez le matériel recherché : nous vous répondons avec une proposition et un prix.'), 'action' => '<a class="btn-primary" href="'.lroute('quote.create', ['domaine' => 'commerce']).'">'.e(__('Demander un prix')).'</a>'])
            @else
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($products as $p)
                        <a href="{{ lroute('shop.show', $p->slugFor()) }}" class="card card-hover flex flex-col overflow-hidden no-underline">
                            <div class="aspect-square bg-mist">@if ($p->image)<img src="{{ $p->image->url(480) }}" alt="{{ $p->image->tr('alt') }}" class="size-full object-contain p-4" loading="lazy">@else<div class="flex size-full items-center justify-center text-energy/40"><x-lucide name="package" class="size-14" /></div>@endif</div>
                            <div class="flex flex-1 flex-col p-5">
                                @if ($p->is_demo)<x-demo-badge class="mb-2" />@endif
                                <p class="text-[13px] font-semibold text-energy">{{ \App\Http\Controllers\Site\CatalogController::categoryLabels()[$p->category] ?? $p->category }}@if ($p->brand) · {{ $p->brand }}@endif</p>
                                <h2 class="mt-1.5 flex-1 text-[17px] font-bold text-navy">{{ $p->tr('name') }}</h2>
                                <p class="mt-3 text-[15px] font-semibold text-deep">{{ $p->show_price && $p->price ? money($p->price, $p->currency) : __('Prix sur demande') }}</p>
                            </div>
                        </a>
                    @endforeach
                </div>
                <div class="mt-10">{{ $products->links() }}</div>
            @endif
        </div>

        <div class="mt-14 rounded-lg bg-mist p-6 text-[15px] text-steel sm:p-8">
            <p class="flex gap-3"><x-lucide name="info" class="mt-0.5 size-5 shrink-0 text-energy" /><span>{{ __('La commande et le paiement en ligne (mobile money, carte, virement) seront ouverts dans une prochaine étape. Aujourd\'hui, chaque fiche permet de demander un prix et un conseil personnalisé.') }}</span></p>
        </div>
    </section>
@endsection
