@extends('layouts.site', ['title' => null, 'description' => __('ELECINFO à Kinshasa : électricité BT/HT, énergie solaire, informatique, électronique et maintenance. Visite technique avant devis, rapport après chaque intervention.')])

@section('content')
    {{-- Héros --}}
    <section class="on-dark relative overflow-hidden bg-night text-white">
        <div class="bg-circuit absolute inset-0 opacity-60" aria-hidden="true"></div>
        <div class="arc-deco -right-40 -bottom-56 size-[520px]" aria-hidden="true"></div>
        <div class="wrap relative grid items-center gap-10 py-16 sm:py-20 lg:grid-cols-12 lg:py-24">
            <div class="lg:col-span-6">
                <p class="eyebrow">{{ company('descriptor.'.app()->getLocale()) }}</p>
                <h1 class="h-display mt-4 text-white">{{ __('L\'énergie qui fonctionne, de l\'étude à la maintenance.') }}</h1>
                <p class="lead mt-5 max-w-xl">{{ __('Installations électriques, solaire avec stockage, réseaux informatiques et électronique à Kinshasa. Nous dimensionnons selon votre besoin réel, posons selon les normes et restons là après la pose.') }}</p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="{{ lroute('quote.create') }}" class="btn bg-white text-deep hover:bg-mist">{{ __('Demander un devis') }} <x-lucide name="arrow-right" class="size-4" /></a>
                    <a href="{{ lroute('simulator') }}" class="btn-solar"><x-lucide name="calculator" class="size-4" /> {{ __('Simuler mon installation solaire') }}</a>
                </div>
                <ul class="mt-10 grid gap-3 text-[15px] sm:grid-cols-3 sm:gap-5">
                    @foreach ([__('Visite technique avant chaque devis'), __('Rapport écrit après chaque intervention'), __('Un seul interlocuteur responsable')] as $proof)
                        <li class="flex items-start gap-2.5"><span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-leaf/20 text-leaf"><x-lucide name="check" class="size-3.5" /></span><span class="text-[#D5DDD8]">{{ $proof }}</span></li>
                    @endforeach
                </ul>
            </div>
            <div class="lg:col-span-6">
                <div class="mx-auto max-w-[560px] rounded-2xl border border-white/10 bg-white/[.03] p-4 sm:p-6">
                    @include('partials.hero-illustration')
                </div>
            </div>
        </div>
    </section>

    {{-- Bandeau urgence --}}
    <section class="border-b border-line bg-mist">
        <div class="wrap flex flex-col gap-4 py-5 sm:flex-row sm:items-center sm:justify-between">
            <p class="flex items-center gap-3 text-[15px] text-navy">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-signal/20 text-[#8A5A00]"><x-lucide name="circle-alert" class="size-5" /></span>
                <span><strong class="font-semibold">{{ __('Une panne, une coupure, un équipement à l\'arrêt ?') }}</strong> {{ __('Signalez-la en ligne, nous vous rappelons pour organiser l\'intervention.') }}</span>
            </p>
            <div class="flex shrink-0 flex-wrap gap-2">
                <a href="{{ lroute('intervention.create') }}" class="btn-primary btn-sm">{{ __('Demander une intervention') }}</a>
                <a href="{{ phone_href(company('phones')[0]) }}" class="btn-secondary btn-sm"><x-lucide name="phone" class="size-4" /> {{ company('phones')[0] }}</a>
            </div>
        </div>
    </section>

    {{-- Services --}}
    <section class="py-20 sm:py-24" aria-labelledby="services-title">
        <div class="wrap">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div class="max-w-2xl">
                    <p class="eyebrow">{{ __('Nos services') }}</p>
                    <h2 id="services-title" class="h-section mt-3">{{ __('L\'énergie et le numérique, réunis chez un même intégrateur') }}</h2>
                </div>
                <a href="{{ lroute('services.index') }}" class="inline-flex items-center gap-1.5 font-semibold no-underline">{{ __('Tous les services') }} <x-lucide name="arrow-right" class="size-4" /></a>
            </div>
            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($services as $s)
                    <a href="{{ lroute('services.show', $s->slugFor()) }}" class="card card-hover group flex flex-col p-6 no-underline">
                        <span class="flex size-12 items-center justify-center rounded-md bg-deep/8 text-energy transition group-hover:bg-deep group-hover:text-white">
                            <x-lucide :name="$s->icon ?: 'zap'" class="size-6" />
                        </span>
                        <h3 class="mt-5 text-xl font-bold">{{ $s->tr('title') }}</h3>
                        <p class="mt-2 flex-1 text-[15px] leading-relaxed text-steel">{{ $s->tr('summary') }}</p>
                        <span class="mt-5 inline-flex items-center gap-1.5 text-[15px] font-semibold text-deep">{{ __('Voir le service') }} <x-lucide name="arrow-right" class="size-4 transition group-hover:translate-x-0.5" /></span>
                    </a>
                @endforeach
                <div class="flex flex-col justify-between rounded-lg bg-depth p-6 text-white">
                    <div>
                        <x-lucide name="clipboard-check" class="size-8 text-lime" />
                        <h3 class="mt-5 text-xl font-bold text-white">{{ __('Contrats de maintenance') }}</h3>
                        <p class="mt-2 text-[15px] leading-relaxed text-white/80">{{ __('Visites préventives planifiées, délais d\'intervention écrits et historique de vos équipements.') }}</p>
                    </div>
                    <a href="{{ lroute('contracts') }}" class="btn-ghost-light mt-6 self-start">{{ __('Découvrir les contrats') }}</a>
                </div>
            </div>
        </div>
    </section>

    {{-- Méthode --}}
    <section class="bg-mist py-20 sm:py-24" aria-labelledby="method-title">
        <div class="wrap">
            <div class="max-w-2xl">
                <p class="eyebrow">{{ __('Notre méthode') }}</p>
                <h2 id="method-title" class="h-section mt-3">{{ __('Étudier avant de vendre, installer selon les règles, rester après la pose') }}</h2>
            </div>
            <ol class="mt-12 grid gap-8 md:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['search', __('Visite et étude'), __('Un technicien relève vos besoins, vos équipements et les contraintes du site.')],
                    ['file-text', __('Devis clair'), __('Matériel, main-d\'œuvre et délais détaillés. Vous acceptez ou refusez en ligne.')],
                    ['hard-hat', __('Installation aux normes'), __('Pose par une équipe équipée, câblage ordonné, essais et mise en service documentés.')],
                    ['refresh-cw', __('Suivi et maintenance'), __('Rapport d\'intervention, garanties tracées et maintenance préventive planifiée.')],
                ] as $i => [$icon, $t, $d])
                    <li class="relative">
                        <div class="flex items-center gap-3">
                            <span class="flex size-12 items-center justify-center rounded-full border-2 border-energy bg-white font-display text-lg font-bold text-deep">{{ $i + 1 }}</span>
                            @if ($i < 3)<span class="hidden h-0.5 flex-1 bg-energy/30 lg:block" aria-hidden="true"></span>@endif
                        </div>
                        <h3 class="mt-5 flex items-center gap-2 text-lg font-bold"><x-lucide :name="$icon" class="size-5 text-energy" /> {{ $t }}</h3>
                        <p class="mt-2 text-[15px] leading-relaxed text-steel">{{ $d }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- Simulateur --}}
    <section class="py-20 sm:py-24" aria-labelledby="sim-title">
        <div class="wrap">
            <div class="on-dark relative overflow-hidden rounded-2xl bg-navy px-6 py-12 sm:px-12 lg:py-16">
                <div class="arc-deco -top-40 -right-24 size-96 border-lime/20" aria-hidden="true"></div>
                <div class="relative grid items-center gap-10 lg:grid-cols-2">
                    <div>
                        <p class="eyebrow">{{ __('Simulateur solaire') }}</p>
                        <h2 id="sim-title" class="h-section mt-3 text-white">{{ __('Combien de panneaux et de batteries pour votre maison ou votre bureau ?') }}</h2>
                        <p class="lead mt-4">{{ __('Listez vos appareils et leurs heures d\'utilisation : le simulateur estime la consommation, la puissance photovoltaïque, les batteries et l\'onduleur. Un ingénieur valide ensuite l\'étude sur place.') }}</p>
                        <a href="{{ lroute('simulator') }}" class="btn-solar mt-8">{{ __('Lancer la simulation') }} <x-lucide name="arrow-right" class="size-4" /></a>
                    </div>
                    <dl class="grid grid-cols-2 gap-4">
                        @foreach ([['gauge', __('Consommation'), 'kWh/j'], ['sun', __('Puissance crête'), 'Wc'], ['battery-charging', __('Stockage'), 'kWh'], ['plug-zap', __('Onduleur'), 'kVA']] as [$icon, $label, $unit])
                            <div class="rounded-lg border border-white/10 bg-white/[.04] p-5">
                                <x-lucide :name="$icon" class="size-6 text-lime" />
                                <dt class="mt-4 text-sm text-[#A9B6BC]">{{ $label }}</dt>
                                <dd class="mt-1 font-display text-2xl font-bold text-white">{{ $unit }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </div>
        </div>
    </section>

    @if ($caseStudies->isNotEmpty())
        <section class="pb-20 sm:pb-24" aria-labelledby="work-title">
            <div class="wrap">
                <div class="flex items-end justify-between gap-4">
                    <div><p class="eyebrow">{{ __('Réalisations') }}</p><h2 id="work-title" class="h-section mt-3">{{ __('Des installations qui fonctionnent') }}</h2></div>
                    <a href="{{ lroute('realisations.index') }}" class="hidden items-center gap-1.5 font-semibold no-underline sm:inline-flex">{{ __('Toutes les réalisations') }} <x-lucide name="arrow-right" class="size-4" /></a>
                </div>
                <div class="mt-10 grid gap-6 md:grid-cols-3">
                    @foreach ($caseStudies as $cs)
                        @include('site.partials.case-card', ['cs' => $cs])
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if ($testimonials->isNotEmpty())
        <section class="bg-mist py-20" aria-labelledby="testi-title">
            <div class="wrap">
                <p class="eyebrow">{{ __('Ils nous font confiance') }}</p>
                <h2 id="testi-title" class="h-section mt-3">{{ __('Témoignages de clients') }}</h2>
                <div class="mt-10 grid gap-6 md:grid-cols-3">
                    @foreach ($testimonials as $t)
                        <figure class="card p-6">
                            <blockquote class="text-[16px] leading-relaxed text-navy">« {{ $t->tr('quote') }} »</blockquote>
                            <figcaption class="mt-4 text-sm"><strong class="font-semibold">{{ $t->author_name }}</strong>@if ($t->author_role)<span class="text-steel"> · {{ $t->author_role }}</span>@endif</figcaption>
                        </figure>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if ($posts->isNotEmpty())
        <section class="py-20" aria-labelledby="news-title">
            <div class="wrap">
                <div class="flex items-end justify-between gap-4">
                    <div><p class="eyebrow">{{ __('Actualités et conseils') }}</p><h2 id="news-title" class="h-section mt-3">{{ __('Comprendre pour mieux choisir') }}</h2></div>
                    <a href="{{ lroute('blog.index') }}" class="hidden items-center gap-1.5 font-semibold no-underline sm:inline-flex">{{ __('Tous les articles') }} <x-lucide name="arrow-right" class="size-4" /></a>
                </div>
                <div class="mt-10 grid gap-6 md:grid-cols-3">
                    @foreach ($posts as $post)
                        @include('site.partials.post-card', ['post' => $post])
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if ($partners->isNotEmpty())
        <section class="border-t border-line py-14" aria-labelledby="partners-title">
            <div class="wrap">
                <h2 id="partners-title" class="text-center text-sm font-semibold tracking-wider text-steel uppercase">{{ __('Partenaires et marques') }}</h2>
                <div class="mt-8 flex flex-wrap items-center justify-center gap-x-12 gap-y-6">
                    @foreach ($partners as $p)
                        @if ($p->logo)
                            <img src="{{ $p->logo->url(320) }}" alt="{{ $p->name }}" class="h-10 w-auto opacity-80 grayscale transition hover:opacity-100 hover:grayscale-0" loading="lazy">
                        @else
                            <span class="font-display text-lg font-bold text-steel">{{ $p->name }}</span>
                        @endif
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @include('site.partials.cta-band')
@endsection
