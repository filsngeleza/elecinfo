@php
    $title = $category ? $category->tr('name') : __('Boutique');
    $pricing = app(\App\Services\ShopPricing::class);
    $shopSvc = app(\App\Services\ShopService::class);
    $C = \App\Http\Controllers\Site\CatalogController::class;
@endphp
@extends('layouts.site', ['title' => $category ? __(':categorie à Kinshasa', ['categorie' => $category->tr('name')]) : __('Matériel solaire et électrique à Kinshasa'), 'description' => $category ? ($category->tr('description') ?: __(':categorie à Kinshasa : matériel livré seul ou installé par ELECINFO, avec conseil technique et service après-vente.', ['categorie' => $category->tr('name')])) : __('Panneaux solaires, batteries, onduleurs, matériel électrique, informatique et électronique à Kinshasa : livrés seuls ou installés par ELECINFO, avec garantie.')])

@section('content')
    @include('site.partials.page-hero', ['heading' => $title, 'intro' => $category?->tr('description') ?: __('Matériel solaire, électrique, informatique et électronique, fourni seul ou avec installation. Commandez en ligne les produits affichés avec un prix, ou demandez un prix pour les autres.'), 'crumbs' => array_values(array_filter([[__('Boutique'), $category ? lroute('shop.index') : null], $category ? [$category->tr('name'), null] : null]))])

    <section class="wrap grid gap-10 py-12 lg:grid-cols-[260px_1fr]">
        <aside class="space-y-8">
            <nav aria-label="{{ __('Catégories') }}">
                <h2 class="text-sm font-bold tracking-wide text-steel uppercase">{{ __('Catégories') }}</h2>
                <ul class="mt-3 space-y-1 text-[15px]">
                    <li><a href="{{ lroute('shop.index', array_filter(['q' => $q])) }}" class="no-underline {{ ! $category ? 'font-bold text-deep' : 'text-navy' }}">{{ __('Tous les produits') }}</a></li>
                    @foreach ($tree as $c)
                        <li><a href="{{ lroute('shop.category', $c->slugFor()) }}" class="no-underline {{ $category?->id === $c->id ? 'font-bold text-deep' : 'text-navy' }}">{{ $c->tr('name') }}</a>
                            @if ($c->children->isNotEmpty())
                                <ul class="mt-1 ml-3 space-y-1 border-l border-line pl-3 text-sm">@foreach ($c->children as $s)<li><a href="{{ lroute('shop.category', $s->slugFor()) }}" class="no-underline {{ $category?->id === $s->id ? 'font-bold text-deep' : 'text-steel' }}">{{ $s->tr('name') }}</a></li>@endforeach</ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </nav>

            @if ($featureKeys)
                <form method="get" class="space-y-4">
                    <h2 class="text-sm font-bold tracking-wide text-steel uppercase">{{ __('Filtrer') }}</h2>
                    @if ($q)<input type="hidden" name="q" value="{{ $q }}">@endif
                    @foreach ($featureKeys as $k)
                        <fieldset>
                            <legend class="text-sm font-semibold">{{ $C::featureLabel($k) }}</legend>
                            <div class="mt-1 flex gap-2">
                                <label class="sr-only" for="f_{{ $k }}_min">{{ __('Minimum') }}</label><input id="f_{{ $k }}_min" name="f_{{ $k }}_min" type="number" step="any" min="0" value="{{ $filters[$k]['min'] ?? '' }}" class="input" placeholder="{{ __('min') }}">
                                <label class="sr-only" for="f_{{ $k }}_max">{{ __('Maximum') }}</label><input id="f_{{ $k }}_max" name="f_{{ $k }}_max" type="number" step="any" min="0" value="{{ $filters[$k]['max'] ?? '' }}" class="input" placeholder="{{ __('max') }}">
                            </div>
                        </fieldset>
                    @endforeach
                    <div class="flex gap-2"><button class="btn-primary btn-sm" type="submit">{{ __('Appliquer') }}</button>@if ($filters)<a class="btn-secondary btn-sm" href="{{ url()->current().($q ? '?q='.urlencode($q) : '') }}">{{ __('Effacer') }}</a>@endif</div>
                </form>
            @endif
        </aside>

        <div>
            <form method="get" class="flex flex-col gap-3 sm:flex-row sm:items-center" role="search">
                <label for="q" class="sr-only">{{ __('Rechercher') }}</label>
                <div class="relative flex-1"><x-lucide name="search" class="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-steel" /><input id="q" name="q" value="{{ $q }}" class="input pl-10" placeholder="{{ __('Rechercher un produit, une marque, une référence') }}"></div>
                <button class="btn-primary" type="submit">{{ __('Rechercher') }}</button>
            </form>
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-steel">
                <p>{{ trans_choice(':count produit|:count produits', $products->total(), ['count' => $products->total()]) }}</p>
                @if ($compare)<a href="{{ lroute('shop.compare') }}" class="inline-flex items-center gap-1.5 font-semibold"><x-lucide name="scale" class="size-4" /> {{ __('Comparer (:n)', ['n' => count($compare)]) }}</a>@endif
            </div>

            <div class="mt-6">
                @if ($products->isEmpty())
                    @include('site.partials.empty', ['icon' => 'package', 'title' => $q || $category || $filters ? __('Aucun produit ne correspond à votre recherche') : __('Catalogue en cours de mise en ligne'), 'text' => __('Décrivez le matériel recherché : nous vous répondons avec une proposition et un prix.'), 'action' => '<a class="btn-primary" href="'.lroute('quote.create', ['domaine' => 'commerce']).'">'.e(__('Demander un prix')).'</a>'])
                @else
                    <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($products as $p)
                            @php $a = $shopSvc->availability($p); @endphp
                            <article class="card card-hover flex flex-col overflow-hidden">
                                <a href="{{ lroute('shop.show', $p->slugFor()) }}" class="aspect-square bg-mist no-underline">@if ($p->image)<img src="{{ $p->image->url(480) }}" alt="{{ $p->image->tr('alt') }}" class="size-full object-contain p-4" loading="lazy">@else<span class="flex size-full items-center justify-center text-energy/40"><x-lucide name="package" class="size-14" /></span>@endif</a>
                                <div class="flex flex-1 flex-col p-5">
                                    @if ($p->is_demo)<x-demo-badge class="mb-2" />@endif
                                    <p class="text-[13px] font-semibold text-deep">{{ $C::categoryLabels()[$p->category] ?? $p->category }}@if ($p->brand) · {{ $p->brand }}@endif</p>
                                    <h2 class="mt-1.5 flex-1 text-[17px] font-bold"><a href="{{ lroute('shop.show', $p->slugFor()) }}" class="text-navy no-underline">{{ $p->tr('name') }}</a></h2>
                                    <p class="mt-3 text-[15px]">@include('site.shop._price', ['p' => $p, 'price' => $pricing->priceFor($p, $client)])</p>
                                    <div class="mt-2">@include('site.shop._availability', ['a' => $a])</div>
                                    <div class="mt-4 flex flex-wrap gap-2">
                                        @if ($a['orderable'])
                                            <form method="post" action="{{ lroute('cart.add') }}">@csrf<input type="hidden" name="product" value="{{ $p->id }}"><button class="btn-primary btn-sm" type="submit"><x-lucide name="shopping-cart" class="size-4" /> {{ __('Ajouter au panier') }}</button></form>
                                        @else
                                            <a class="btn-secondary btn-sm" href="{{ lroute('quote.create', ['domaine' => 'commerce', 'produit' => $p->tr('name').($p->sku ? ' ('.$p->sku.')' : '')]) }}">{{ __('Demander un prix') }}</a>
                                        @endif
                                        <form method="post" action="{{ lroute('shop.compare.toggle', $p->id) }}">@csrf<button class="btn-sm btn text-steel hover:bg-mist" type="submit" aria-pressed="{{ in_array($p->id, $compare, true) ? 'true' : 'false' }}"><x-lucide name="scale" class="size-4" /> {{ in_array($p->id, $compare, true) ? __('Retirer de la comparaison') : __('Comparer') }}</button></form>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                    <div class="mt-10">{{ $products->links() }}</div>
                @endif
            </div>
        </div>
    </section>
@endsection
