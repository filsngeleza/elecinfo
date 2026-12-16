{{-- En-tête de page intérieure : fil d'Ariane, titre, introduction. --}}
@php $crumbs = $crumbs ?? []; @endphp
<section class="on-dark relative overflow-hidden bg-night text-white">
    <div class="bg-circuit absolute inset-0 opacity-50" aria-hidden="true"></div>
    <div class="arc-deco -right-32 -bottom-64 size-[440px]" aria-hidden="true"></div>
    <div class="wrap relative py-12 sm:py-16">
        <nav aria-label="{{ __('Fil d\'Ariane') }}" class="text-[13px]">
            <ol class="flex flex-wrap items-center gap-1.5 text-[#A9B6BC]">
                <li><a href="{{ lroute('home') }}" class="text-[#A9B6BC] no-underline hover:text-white">{{ __('Accueil') }}</a></li>
                @foreach ($crumbs as [$label, $url])
                    <li class="flex items-center gap-1.5"><x-lucide name="chevron-right" class="size-3.5" />
                        @if ($url)<a href="{{ $url }}" class="text-[#A9B6BC] no-underline hover:text-white">{{ $label }}</a>@else<span aria-current="page" class="text-white">{{ $label }}</span>@endif
                    </li>
                @endforeach
            </ol>
        </nav>
        @isset($eyebrow)<p class="eyebrow mt-6">{{ $eyebrow }}</p>@endisset
        <h1 class="mt-3 max-w-4xl font-display text-[2rem] leading-tight font-bold text-white sm:text-[2.75rem]">{{ $heading }}</h1>
        @if (! empty($intro))<p class="lead mt-4 max-w-3xl">{{ $intro }}</p>@endif
        {{ $slot ?? '' }}
    </div>
</section>
@php
    $ld = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => []];
    $ld['itemListElement'][] = ['@type' => 'ListItem', 'position' => 1, 'name' => __('Accueil'), 'item' => lroute('home')];
    foreach ($crumbs as $i => [$label, $url]) {
        $ld['itemListElement'][] = ['@type' => 'ListItem', 'position' => $i + 2, 'name' => $label, 'item' => $url ?: url()->current()];
    }
@endphp
@push('head')<script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>@endpush
