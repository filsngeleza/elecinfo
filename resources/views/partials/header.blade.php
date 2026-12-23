@php
    $locale = app()->getLocale();
    $alternates = alternate_urls();
    $navServices = \App\Support\SiteData::services();
    $c = company();
    $aboutLinks = [
        ['about', __('À propos')],
        ['vision', __('Vision et valeurs')],
        ['partners', __('Partenaires')],
        ['blog.index', __('Actualités')],
        ['careers.index', __('Carrières')],
        ['faq', __('FAQ')],
    ];
@endphp
<div class="hidden bg-navy text-[13px] text-[#A9B6BC] md:block">
    <div class="wrap flex h-9 items-center justify-between gap-6">
        <div class="flex items-center gap-5">
            @foreach ($c['phones'] as $p)
                <a href="{{ phone_href($p) }}" class="inline-flex items-center gap-1.5 text-[#A9B6BC] no-underline hover:text-white"><x-lucide name="phone" class="size-3.5" />{{ $p }}</a>
            @endforeach
            <a href="mailto:{{ $c['email'] }}" class="inline-flex items-center gap-1.5 text-[#A9B6BC] no-underline hover:text-white"><x-lucide name="mail" class="size-3.5" />{{ $c['email'] }}</a>
        </div>
        <div class="flex items-center gap-4">
            <span class="inline-flex items-center gap-1.5"><x-lucide name="map-pin" class="size-3.5" />Kalamu, Kinshasa</span>
            <nav aria-label="{{ __('Langue') }}" class="flex items-center gap-1">
                @foreach (config('elecinfo.locales') as $l => $label)
                    <a href="{{ $alternates[$l] }}" hreflang="{{ $l }}" lang="{{ $l }}" @if ($l === $locale) aria-current="true" @endif
                       class="rounded px-1.5 py-0.5 font-semibold uppercase no-underline {{ $l === $locale ? 'bg-white/10 text-white' : 'text-[#A9B6BC] hover:text-white' }}">{{ $l }}</a>
                @endforeach
            </nav>
        </div>
    </div>
</div>

<header x-data="{ open: false, menu: null }" @keydown.escape.window="open = false; menu = null"
        class="sticky top-0 z-30 border-b border-line/80 bg-white/95 backdrop-blur supports-[backdrop-filter]:bg-white/85">
    <div class="wrap flex h-[72px] items-center justify-between gap-4">
        <a href="{{ lroute('home') }}" class="shrink-0" aria-label="ELECINFO, {{ __('accueil') }}">
            <img src="{{ asset('brand/elecinfo_logo-secondaire-horizontal-sans-signature_couleur.svg') }}" alt="ELECINFO" width="172" height="46" class="h-10 w-auto sm:h-11">
        </a>

        {{-- Menu complet à partir de 1200 px : en dessous, il ne tient pas sur une ligne et le menu mobile prend le relais. --}}
        <nav class="hidden items-center gap-0.5 min-[1200px]:flex" aria-label="{{ __('Navigation principale') }}">
            <div class="relative" @click.outside="menu === 'services' && (menu = null)">
                <button type="button" @click="menu = menu === 'services' ? null : 'services'" :aria-expanded="menu === 'services'"
                        class="inline-flex min-h-11 items-center gap-1 rounded-md px-2.5 text-[15px] font-semibold whitespace-nowrap text-navy hover:text-deep {{ request()->routeIs($locale.'.services.*') ? 'text-deep' : '' }}">
                    {{ __('Services') }} <x-lucide name="chevron-down" class="size-4 transition" ::class="menu === 'services' && 'rotate-180'" />
                </button>
                <div x-cloak x-show="menu === 'services'" x-transition.opacity.duration.150ms
                     class="absolute top-full left-1/2 mt-2 w-[min(92vw,720px)] -translate-x-1/2 rounded-lg border border-line bg-white p-3 shadow-card">
                    <div class="grid gap-1 sm:grid-cols-2">
                        @foreach ($navServices as $s)
                            <a href="{{ lroute('services.show', $s->slugFor()) }}" class="group flex gap-3 rounded-md p-3 no-underline hover:bg-mist">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-md bg-deep/8 text-energy group-hover:bg-deep group-hover:text-white">
                                    <x-lucide :name="$s->icon ?: 'zap'" class="size-5" />
                                </span>
                                <span>
                                    <span class="block text-[15px] font-semibold text-navy">{{ $s->tr('title') }}</span>
                                    <span class="mt-0.5 line-clamp-2 block text-[13px] leading-snug text-steel">{{ $s->tr('summary') }}</span>
                                </span>
                            </a>
                        @endforeach
                    </div>
                    <div class="mt-2 flex items-center justify-between rounded-md bg-mist px-4 py-3 text-sm">
                        <span class="text-steel">{{ __('Un besoin précis ? Décrivez-le, nous vous rappelons.') }}</span>
                        <a href="{{ lroute('services.index') }}" class="inline-flex items-center gap-1 font-semibold no-underline">{{ __('Tous les services') }} <x-lucide name="arrow-right" class="size-4" /></a>
                    </div>
                </div>
            </div>
            <a href="{{ lroute('realisations.index') }}" class="inline-flex min-h-11 items-center rounded-md px-2.5 text-[15px] font-semibold whitespace-nowrap no-underline {{ request()->routeIs($locale.'.realisations.*', $locale.'.projects.*') ? 'text-deep' : 'text-navy hover:text-deep' }}">{{ __('Réalisations') }}</a>
            <a href="{{ lroute('simulator') }}" class="inline-flex min-h-11 items-center rounded-md px-2.5 text-[15px] font-semibold whitespace-nowrap no-underline {{ request()->routeIs($locale.'.simulator') ? 'text-deep' : 'text-navy hover:text-deep' }}">{{ __('Simulateur solaire') }}</a>
            <a href="{{ lroute('shop.index') }}" class="inline-flex min-h-11 items-center rounded-md px-2.5 text-[15px] font-semibold whitespace-nowrap no-underline {{ request()->routeIs($locale.'.shop.*') ? 'text-deep' : 'text-navy hover:text-deep' }}">{{ __('Matériel') }}</a>
            <div class="relative" @click.outside="menu === 'about' && (menu = null)">
                <button type="button" @click="menu = menu === 'about' ? null : 'about'" :aria-expanded="menu === 'about'"
                        class="inline-flex min-h-11 items-center gap-1 rounded-md px-2.5 text-[15px] font-semibold whitespace-nowrap text-navy hover:text-deep">
                    {{ __('L\'entreprise') }} <x-lucide name="chevron-down" class="size-4" />
                </button>
                <div x-cloak x-show="menu === 'about'" x-transition.opacity.duration.150ms class="absolute top-full right-0 mt-2 w-60 rounded-lg border border-line bg-white p-2 shadow-card">
                    @foreach ($aboutLinks as [$r, $label])
                        <a href="{{ lroute($r) }}" class="block rounded-md px-3 py-2.5 text-[15px] font-medium text-navy no-underline hover:bg-mist">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            <a href="{{ lroute('contact') }}" class="inline-flex min-h-11 items-center rounded-md px-2.5 text-[15px] font-semibold whitespace-nowrap no-underline {{ request()->routeIs($locale.'.contact') ? 'text-deep' : 'text-navy hover:text-deep' }}">{{ __('Contact') }}</a>
        </nav>

        <div class="flex items-center gap-2">
            @unless (auth()->user()?->is_staff)
                <a href="{{ lroute('cart.show') }}" class="inline-flex size-11 items-center justify-center rounded-md text-navy no-underline hover:text-deep" title="{{ __('Panier') }}"><x-lucide name="shopping-cart" class="size-5" /><span class="sr-only">{{ __('Panier') }}</span></a>
            @endunless
            <a href="{{ auth()->check() && ! auth()->user()->is_staff ? lroute('portal.dashboard') : lroute('login') }}" class="hidden size-11 items-center justify-center rounded-md text-navy no-underline hover:text-deep xl:inline-flex" title="{{ __('Espace client') }}">
                <x-lucide name="user" class="size-5" /><span class="sr-only">{{ __('Espace client') }}</span>
            </a>
            <a href="{{ lroute('quote.create') }}" class="btn-primary hidden whitespace-nowrap sm:inline-flex">{{ __('Demander un devis') }}</a>
            <button type="button" class="inline-flex size-11 items-center justify-center rounded-md text-navy min-[1200px]:hidden" @click="open = !open" :aria-expanded="open" aria-controls="menu-mobile">
                <span class="sr-only">{{ __('Menu') }}</span>
                <x-lucide name="menu" class="size-6" x-show="!open" />
                <x-lucide name="x" class="size-6" x-show="open" x-cloak />
            </button>
        </div>
    </div>

    <div id="menu-mobile" x-cloak x-show="open" x-transition.opacity class="max-h-[calc(100dvh-72px)] overflow-y-auto border-t border-line bg-white min-[1200px]:hidden">
        <nav class="wrap pt-4 pb-24 md:pb-4" aria-label="{{ __('Navigation mobile') }}">
            <p class="px-1 pb-2 text-xs font-semibold tracking-wider text-steel uppercase">{{ __('Services') }}</p>
            {{-- Mode téléphone : services en tuiles, à portée de pouce --}}
            <div class="grid grid-cols-2 gap-2">
                @foreach ($navServices as $s)
                    <a href="{{ lroute('services.show', $s->slugFor()) }}" class="flex min-h-16 items-center gap-2.5 rounded-xl border border-line bg-mist/60 p-2.5 text-[13.5px] leading-tight font-semibold text-navy no-underline active:scale-[0.98] hover:border-deep/40">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-white text-energy shadow-sm"><x-lucide :name="$s->icon ?: 'zap'" class="size-5" /></span>
                        <span class="min-w-0 hyphens-auto break-words">{{ $s->tr('title') }}</span>
                    </a>
                @endforeach
            </div>
            <div class="my-3 border-t border-line"></div>
            @foreach ([['realisations.index', __('Réalisations')], ['simulator', __('Simulateur solaire')], ['shop.index', __('Matériel')], ['intervention.create', __('Demande d\'intervention')], ...$aboutLinks, ['contact', __('Contact')]] as [$r, $label])
                <a href="{{ lroute($r) }}" class="flex min-h-12 items-center justify-between border-b border-line/60 px-2 text-[16px] font-medium text-navy no-underline last-of-type:border-0 hover:bg-mist">{{ $label }} <x-lucide name="chevron-right" class="size-4 text-steel" /></a>
            @endforeach
            <div class="mt-4 grid gap-2">
                <a href="{{ lroute('quote.create') }}" class="btn-primary w-full">{{ __('Demander un devis') }}</a>
                <a href="{{ lroute('login') }}" class="btn-secondary w-full">{{ __('Espace client') }}</a>
            </div>
            <div class="mt-4 flex items-center justify-between border-t border-line pt-4 text-sm">
                <a href="{{ phone_href($c['phones'][0]) }}" class="inline-flex items-center gap-2 font-semibold no-underline"><x-lucide name="phone" class="size-4" />{{ $c['phones'][0] }}</a>
                <div class="flex gap-1">
                    @foreach (config('elecinfo.locales') as $l => $label)
                        <a href="{{ $alternates[$l] }}" hreflang="{{ $l }}" class="inline-flex size-11 items-center justify-center rounded-md font-semibold uppercase no-underline {{ $l === $locale ? 'bg-deep text-white' : 'text-navy' }}">{{ $l }}</a>
                    @endforeach
                </div>
            </div>
        </nav>
    </div>
</header>
