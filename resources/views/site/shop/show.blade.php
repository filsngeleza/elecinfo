@extends('layouts.site', ['title' => $product->tr('seo_title') ?: $product->tr('name'), 'description' => $product->tr('seo_description') ?: strip_tags((string) $product->tr('description'))])

@section('content')
    @include('site.partials.page-hero', ['heading' => $product->tr('name'), 'intro' => $product->brand, 'crumbs' => [[__('Matériel'), lroute('shop.index')], [$product->tr('name'), null]]])
    <section class="wrap grid gap-12 py-14 lg:grid-cols-2">
        <div class="aspect-square overflow-hidden rounded-lg bg-mist">@if ($product->image)<img src="{{ $product->image->url(960) }}" alt="{{ $product->image->tr('alt') }}" class="size-full object-contain p-8">@else<div class="flex size-full items-center justify-center text-energy/30"><x-lucide name="package" class="size-24" /></div>@endif</div>
        <div>
            @if ($product->is_demo)<x-demo-badge long class="mb-4" />@endif
            @if ($product->sku)<p class="text-sm text-steel">{{ __('Référence') }} : {{ $product->sku }}</p>@endif
            <p class="mt-2 font-display text-2xl font-bold text-deep">{{ $product->show_price && $product->price ? money($product->price, $product->currency) : __('Prix sur demande') }}</p>
            @if ($product->show_price && $product->price)<p class="text-[13px] text-steel">{{ __('Prix indicatif, hors installation, sous réserve de disponibilité.') }}</p>@endif
            <div class="prose-ei mt-6">{!! \App\Support\Html::clean($product->tr('description')) !!}</div>
            @if ($specs = $product->trRaw('specs'))
                <h2 class="mt-8 text-lg font-bold">{{ __('Caractéristiques techniques') }}</h2>
                <dl class="mt-3 divide-y divide-line border-y border-line text-[15px]">@foreach ($specs as $s)<div class="flex justify-between gap-4 py-2.5"><dt class="text-steel">{{ $s['label'] ?? '' }}</dt><dd class="text-right font-semibold">{{ $s['value'] ?? '' }}</dd></div>@endforeach</dl>
            @endif
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ lroute('quote.create', ['domaine' => 'commerce', 'produit' => $product->tr('name').($product->sku ? ' ('.$product->sku.')' : '')]) }}" class="btn-primary">{{ __('Demander un prix') }}</a>
                @if ($product->datasheet_path)<a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($product->datasheet_path) }}" class="btn-secondary" target="_blank" rel="noopener"><x-lucide name="download" class="size-4" /> {{ __('Fiche technique (PDF)') }}</a>@endif
            </div>
        </div>
    </section>
@endsection
