@php
    $C = \App\Http\Controllers\Site\CatalogController::class;
    $images = $product->files->where('kind', 'image')->filter(fn ($f) => $f->media)->values();
    $docs = $product->files->where('kind', 'document')->filter(fn ($f) => $f->path)->values();
    $features = collect(array_keys(\App\Models\Product::FEATURES))->filter(fn ($k) => $product->feature($k) !== null);
    $avg = $reviews->isNotEmpty() ? round($reviews->avg('rating'), 1) : null;
@endphp
@extends('layouts.site', ['title' => $product->tr('seo_title') ?: $product->tr('name'), 'description' => $product->tr('seo_description') ?: strip_tags((string) $product->tr('description')), 'noindex' => (bool) $product->is_demo])

@section('content')
    @include('site.partials.page-hero', ['heading' => $product->tr('name'), 'intro' => $product->brand, 'crumbs' => array_values(array_filter([[__('Boutique'), lroute('shop.index')], ($c = $product->categories->first()) ? [$c->tr('name'), lroute('shop.category', $c->slugFor())] : null, [$product->tr('name'), null]]))])
    <section class="wrap grid gap-12 py-14 lg:grid-cols-2">
        <div x-data="{ i: 0 }">
            @php $gallery = collect([$product->image])->filter()->merge($images->pluck('media'))->unique('id')->values(); @endphp
            <div class="aspect-square overflow-hidden rounded-lg bg-mist">
                @forelse ($gallery as $n => $m)
                    <img x-show="i === {{ $n }}" @if ($n) x-cloak @endif src="{{ $m->url(960) }}" alt="{{ $m->tr('alt') }}" class="size-full object-contain p-8">
                @empty
                    <div class="flex size-full items-center justify-center text-energy/30"><x-lucide name="package" class="size-24" /></div>
                @endforelse
            </div>
            @if ($gallery->count() > 1)
                <div class="mt-3 flex gap-2">@foreach ($gallery as $n => $m)<button type="button" @click="i = {{ $n }}" class="size-16 overflow-hidden rounded border" :class="i === {{ $n }} ? 'border-deep' : 'border-line'"><img src="{{ $m->url(160) }}" alt="" class="size-full object-contain"><span class="sr-only">{{ __('Image :n', ['n' => $n + 1]) }}</span></button>@endforeach</div>
            @endif
        </div>
        <div>
            @include('site.shop._errors')
            @if ($product->is_demo)<x-demo-badge long class="mb-4" />@endif
            @if ($product->sku)<p class="text-sm text-steel">{{ __('Référence') }} : {{ $product->sku }}</p>@endif
            <p class="mt-2 font-display text-2xl">@include('site.shop._price', ['p' => $product, 'price' => $price])</p>
            @if ($product->show_price && $product->price)<p class="text-[13px] text-steel">{{ __('Prix hors taxes, hors installation.') }}@if ($price['promo'] && $product->promo_ends_at) {{ __('Promotion valable jusqu\'au :date.', ['date' => $product->promo_ends_at->timezone(config('elecinfo.timezone'))->format('d/m/Y')]) }}@endif</p>@endif
            <div class="mt-3 flex flex-wrap items-center gap-4">@include('site.shop._availability', ['a' => $availability])@if ($product->warranty_months)<span class="inline-flex items-center gap-1 text-[13px] text-steel"><x-lucide name="badge-check" class="size-4" /> {{ __('Garantie :n mois', ['n' => $product->warranty_months]) }}</span>@endif @if ($avg)<span class="text-[13px] text-steel">★ {{ num($avg, 1) }} / 5 ({{ $reviews->count() }})</span>@endif</div>

            <div class="mt-6 flex flex-wrap gap-3">
                @if ($availability['orderable'])
                    <form method="post" action="{{ lroute('cart.add') }}" class="flex gap-2">@csrf<input type="hidden" name="product" value="{{ $product->id }}"><label class="sr-only" for="qty">{{ __('Quantité') }}</label><input id="qty" name="quantity" type="number" min="1" max="999" value="1" class="input w-20"><button class="btn-primary" type="submit"><x-lucide name="shopping-cart" class="size-4" /> {{ __('Ajouter au panier') }}</button></form>
                @endif
                <a href="{{ lroute('quote.create', ['domaine' => 'commerce', 'produit' => $product->tr('name').($product->sku ? ' ('.$product->sku.')' : '')]) }}" class="{{ $availability['orderable'] ? 'btn-secondary' : 'btn-primary' }}">{{ $availability['orderable'] ? __('Devis avec installation') : __('Demander un prix') }}</a>
                <form method="post" action="{{ lroute('shop.compare.toggle', $product->id) }}">@csrf<button class="btn text-steel hover:bg-mist" type="submit"><x-lucide name="scale" class="size-4" /> {{ in_array($product->id, $compare, true) ? __('Retirer de la comparaison') : __('Comparer') }}</button></form>
            </div>

            <div class="prose-ei mt-8">{!! \App\Support\Html::clean($product->tr('description')) !!}</div>
            @if ($features->isNotEmpty() || ($specs = $product->trRaw('specs')))
                <h2 class="mt-8 text-lg font-bold">{{ __('Caractéristiques techniques') }}</h2>
                <dl class="mt-3 divide-y divide-line border-y border-line text-[15px]">
                    @foreach ($features as $k)<div class="flex justify-between gap-4 py-2.5"><dt class="text-steel">{{ $C::featureLabel($k) }}</dt><dd class="text-right font-semibold">{{ $C::featureValue($k, $product->feature($k)) }}</dd></div>@endforeach
                    @foreach ((array) ($specs ?? $product->trRaw('specs')) as $s)<div class="flex justify-between gap-4 py-2.5"><dt class="text-steel">{{ $s['label'] ?? '' }}</dt><dd class="text-right font-semibold">{{ $s['value'] ?? '' }}</dd></div>@endforeach
                </dl>
            @endif
            @if ($product->datasheet_path || $docs->isNotEmpty())
                <h2 class="mt-8 text-lg font-bold">{{ __('Documents') }}</h2>
                <ul class="mt-3 space-y-2 text-[15px]">
                    @if ($product->datasheet_path)<li><a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($product->datasheet_path) }}" target="_blank" rel="noopener"><x-lucide name="download" class="inline size-4" /> {{ __('Fiche technique (PDF)') }}</a></li>@endif
                    @foreach ($docs as $d)<li><a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($d->path) }}" target="_blank" rel="noopener"><x-lucide name="download" class="inline size-4" /> {{ $d->tr('title') ?: basename($d->path) }}</a></li>@endforeach
                </ul>
            @endif
        </div>
    </section>

    <section class="wrap pb-16">
        <h2 class="h-section">{{ __('Avis clients') }}</h2>
        <p class="mt-2 text-[15px] text-steel">{{ __('Seuls les clients ayant reçu ce produit peuvent donner leur avis. Chaque avis est relu avant publication.') }}</p>
        @forelse ($reviews as $r)
            <article class="mt-6 border-b border-line pb-6">
                <p class="font-semibold">{{ str_repeat('★', $r->rating) }}{{ str_repeat('☆', 5 - $r->rating) }} @if ($r->title)<span class="ml-2">{{ $r->title }}</span>@endif</p>
                <p class="mt-1 text-sm text-steel">{{ \Illuminate\Support\Str::of($r->user?->name ?? __('Client'))->explode(' ')->first() }} · {{ __('Achat vérifié') }} · {{ $r->created_at->timezone(config('elecinfo.timezone'))->format('d/m/Y') }}</p>
                <p class="mt-2 whitespace-pre-line text-[15px]">{{ $r->body }}</p>
            </article>
        @empty
            <p class="mt-6 text-[15px]">{{ __('Aucun avis publié pour le moment.') }}</p>
        @endforelse
        @if ($canReview)
            <form method="post" action="{{ lroute('shop.review', $product->slugFor()) }}" class="mt-8 max-w-xl space-y-4">
                @csrf
                <h3 class="text-lg font-bold">{{ __('Donner mon avis') }}</h3>
                <div><label class="field-label" for="rating">{{ __('Note') }}</label><select id="rating" name="rating" class="input" required>@for ($n = 5; $n >= 1; $n--)<option value="{{ $n }}">{{ $n }} / 5</option>@endfor</select></div>
                <div><label class="field-label" for="title">{{ __('Titre (facultatif)') }}</label><input id="title" name="title" maxlength="120" class="input"></div>
                <div><label class="field-label" for="body">{{ __('Commentaire') }}</label><textarea id="body" name="body" rows="4" maxlength="2000" required class="input"></textarea></div>
                <button class="btn-primary" type="submit">{{ __('Envoyer mon avis') }}</button>
            </form>
        @endif
    </section>
    @if ($complementary->isNotEmpty())
        <section class="wrap pb-16">
            <h2 class="h-section">{{ __('Souvent commandés avec ce produit') }}</h2>
            <ul class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($complementary as $p)
                    <li class="card p-4"><a href="{{ lroute('shop.show', $p->slugFor()) }}" class="font-bold text-navy no-underline">{{ $p->tr('name') }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
