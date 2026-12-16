@extends('layouts.site', ['title' => $service->tr('seo_title') ?: $service->tr('title'), 'description' => $service->tr('seo_description') ?: $service->tr('summary')])

@section('content')
    @include('site.partials.page-hero', ['heading' => $service->tr('title'), 'eyebrow' => __('Service'), 'intro' => $service->tr('summary'), 'crumbs' => [[__('Services'), lroute('services.index')], [$service->tr('title'), null]]])

    <div class="wrap grid gap-12 py-14 sm:py-20 lg:grid-cols-12">
        <div class="lg:col-span-8">
            @if ($service->image)
                <img src="{{ $service->image->url(960) }}" srcset="{{ $service->image->srcset() }}" sizes="(min-width: 1024px) 800px, 100vw" alt="{{ $service->image->tr('alt') }}" class="mb-10 aspect-[16/9] w-full rounded-lg object-cover">
            @endif
            <div class="prose-ei">{!! \App\Support\Html::clean($service->tr('body') ?? '') !!}</div>

            @if ($offers = $service->trRaw('offers'))
                <h2 class="mt-12 text-2xl font-bold">{{ __('Nos prestations') }}</h2>
                <ul class="mt-6 grid gap-3 sm:grid-cols-2">
                    @foreach ($offers as $o)
                        <li class="flex items-start gap-3 rounded-md border border-line p-4 text-[15px]"><x-lucide name="check" class="mt-0.5 size-5 shrink-0 text-energy" /><span>{{ $o }}</span></li>
                    @endforeach
                </ul>
            @endif

            @if ($faq = $service->trRaw('faq'))
                <h2 class="mt-14 text-2xl font-bold">{{ __('Questions fréquentes') }}</h2>
                <div class="mt-6 divide-y divide-line border-y border-line">
                    @foreach ($faq as $i => $f)
                        <div x-data="{ open: false }">
                            <h3><button type="button" class="flex w-full items-center justify-between gap-4 py-5 text-left text-[17px] font-semibold" @click="open = !open" :aria-expanded="open" aria-controls="faq-{{ $i }}">{{ $f['q'] }}<x-lucide name="chevron-down" class="size-5 shrink-0 text-energy transition" ::class="open && 'rotate-180'" /></button></h3>
                            <div id="faq-{{ $i }}" x-show="open" x-collapse x-cloak><p class="pb-5 text-[15px] leading-relaxed text-steel">{{ $f['a'] }}</p></div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <aside class="lg:col-span-4">
            <div class="sticky top-24 space-y-5">
                <div class="rounded-lg bg-depth p-6 text-white">
                    <h2 class="text-xl font-bold text-white">{{ __('Un projet en :domain ?', ['domain' => mb_strtolower(domain_label($service->domain, true))]) }}</h2>
                    <p class="mt-2 text-[15px] text-white/85">{{ __('Décrivez votre besoin : nous vous rappelons sous 24 heures ouvrées pour organiser la visite technique.') }}</p>
                    <a href="{{ lroute('quote.create', ['domaine' => $service->domain]) }}" class="btn mt-5 w-full bg-white text-deep hover:bg-mist">{{ __('Demander un devis') }}</a>
                    @if ($service->domain === 'solaire')
                        <a href="{{ lroute('simulator') }}" class="btn-solar mt-3 w-full">{{ __('Simuler mon installation') }}</a>
                    @endif
                </div>
                @if ($benefits = $service->trRaw('benefits'))
                    <div class="card p-6">
                        <h2 class="text-lg font-bold">{{ __('Nos engagements') }}</h2>
                        <ul class="mt-4 space-y-3 text-[15px]">
                            @foreach ($benefits as $b)
                                <li class="flex gap-2.5"><x-lucide name="shield-check" class="mt-0.5 size-5 shrink-0 text-energy" />{{ $b }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <div class="card p-6">
                    <h2 class="text-lg font-bold">{{ __('Une panne ?') }}</h2>
                    <p class="mt-2 text-[15px] text-steel">{{ __('Signalez-la en ligne ou appelez-nous.') }}</p>
                    <a href="{{ lroute('intervention.create', ['domaine' => $service->domain]) }}" class="btn-secondary mt-4 w-full">{{ __('Demander une intervention') }}</a>
                </div>
            </div>
        </aside>
    </div>

    @if ($cases->isNotEmpty())
        <section class="bg-mist py-16">
            <div class="wrap">
                <h2 class="h-section">{{ __('Réalisations en :domain', ['domain' => mb_strtolower(domain_label($service->domain, true))]) }}</h2>
                <div class="mt-8 grid gap-6 md:grid-cols-3">@foreach ($cases as $cs) @include('site.partials.case-card', ['cs' => $cs]) @endforeach</div>
            </div>
        </section>
    @endif

    <section class="border-t border-line py-14">
        <div class="wrap">
            <h2 class="text-xl font-bold">{{ __('Nos autres services') }}</h2>
            <div class="mt-6 flex flex-wrap gap-2">
                @foreach ($others as $o)
                    <a href="{{ lroute('services.show', $o->slugFor()) }}" class="inline-flex min-h-11 items-center gap-2 rounded-full border border-line px-4 text-[15px] font-medium text-navy no-underline hover:border-deep hover:text-deep"><x-lucide :name="$o->icon ?: 'zap'" class="size-4 text-energy" />{{ $o->tr('title') }}</a>
                @endforeach
            </div>
        </div>
    </section>
    @php
        $ld = [
            '@context' => 'https://schema.org',
            '@type' => 'Service',
            'name' => $service->tr('title'),
            'description' => \Illuminate\Support\Str::limit(strip_tags((string) $service->tr('summary')), 300),
            'url' => url()->current(),
            'provider' => ['@id' => url('/').'#organisation'],
            'areaServed' => ['@type' => 'City', 'name' => 'Kinshasa'],
            'availableLanguage' => ['fr', 'en'],
        ];
        if ($offers = $service->trRaw('offers')) {
            $ld['hasOfferCatalog'] = ['@type' => 'OfferCatalog', 'name' => $service->tr('title'), 'itemListElement' => collect($offers)->map(fn ($o) => ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => $o]])->values()->all()];
        }
        if ($service->image) {
            $ld['image'] = $service->image->url(1200);
        }
    @endphp
    @push('head')<script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>@endpush
@endsection
