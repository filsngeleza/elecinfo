@php $C = \App\Http\Controllers\Site\CatalogController::class; @endphp
@extends('layouts.site', ['title' => __('Comparer des produits'), 'noindex' => true])

@section('content')
    @include('site.partials.page-hero', ['heading' => __('Comparer des produits'), 'intro' => __('Jusqu\'à :n produits côte à côte.', ['n' => $C::COMPARE_MAX]), 'crumbs' => [[__('Boutique'), lroute('shop.index')], [__('Comparer'), null]]])
    <section class="wrap py-12">
        @if ($products->isEmpty())
            @include('site.partials.empty', ['icon' => 'scale', 'title' => __('Aucun produit à comparer'), 'text' => __('Utilisez le bouton « Comparer » sur les fiches produits.'), 'action' => '<a class="btn-primary" href="'.lroute('shop.index').'">'.e(__('Voir la boutique')).'</a>'])
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] border-collapse text-[15px]">
                    <thead>
                        <tr>
                            <th class="w-48"></th>
                            @foreach ($products as $p)
                                <th class="p-3 text-left align-top">
                                    <a href="{{ lroute('shop.show', $p->slugFor()) }}" class="font-bold text-navy no-underline">{{ $p->tr('name') }}</a>
                                    <form method="post" action="{{ lroute('shop.compare.toggle', $p->id) }}" class="mt-1">@csrf<button class="text-sm text-steel underline" type="submit">{{ __('Retirer') }}</button></form>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line border-y border-line">
                        <tr><th class="p-3 text-left text-steel">{{ __('Prix') }}</th>@foreach ($products as $p)<td class="p-3">@include('site.shop._price', ['p' => $p, 'price' => $prices[$p->id]])</td>@endforeach</tr>
                        <tr><th class="p-3 text-left text-steel">{{ __('Disponibilité') }}</th>@foreach ($products as $p)<td class="p-3">@include('site.shop._availability', ['a' => $availability[$p->id]])</td>@endforeach</tr>
                        <tr><th class="p-3 text-left text-steel">{{ __('Marque') }}</th>@foreach ($products as $p)<td class="p-3">{{ $p->brand ?: '—' }}</td>@endforeach</tr>
                        @foreach ($keys as $k)
                            <tr><th class="p-3 text-left text-steel">{{ $C::featureLabel($k) }}</th>@foreach ($products as $p)<td class="p-3">{{ $C::featureValue($k, $p->feature($k)) }}</td>@endforeach</tr>
                        @endforeach
                        <tr><th class="p-3"></th>@foreach ($products as $p)<td class="p-3">@if ($availability[$p->id]['orderable'])<form method="post" action="{{ lroute('cart.add') }}">@csrf<input type="hidden" name="product" value="{{ $p->id }}"><button class="btn-primary btn-sm" type="submit">{{ __('Ajouter au panier') }}</button></form>@else<a class="btn-secondary btn-sm" href="{{ lroute('quote.create', ['domaine' => 'commerce', 'produit' => $p->tr('name')]) }}">{{ __('Demander un prix') }}</a>@endif</td>@endforeach</tr>
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
