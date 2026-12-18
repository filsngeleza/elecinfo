{{-- Barre d'onglets « mode téléphone » (écrans de moins de 768 px) : accès direct aux actions principales,
     à portée de pouce. Remplace le bouton WhatsApp flottant sur téléphone. --}}
@php
    $locale = app()->getLocale();
    $tabPhone = company('phones.0');
    $tabWa = \App\Support\WhatsAppButton::forView($title ?? null) !== null;
    $tab = fn (bool $active) => 'flex flex-1 flex-col items-center justify-end gap-1 pb-2 text-[11px] font-semibold no-underline transition active:scale-95 '
        .($active ? 'text-deep' : 'text-steel hover:text-navy');
@endphp
<nav x-data="{ unread: false }" @whatsapp-unread.window="unread = $event.detail"
     class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white/95 shadow-[0_-4px_16px_rgba(12,30,38,0.08)] backdrop-blur md:hidden"
     style="padding-bottom: env(safe-area-inset-bottom)" aria-label="{{ __('Actions rapides') }}" data-tabbar>
    <div class="mx-auto flex h-16 max-w-md items-stretch px-1">
        <a href="{{ lroute('home') }}" class="{{ $tab(request()->routeIs($locale.'.home')) }}" @if (request()->routeIs($locale.'.home')) aria-current="page" @endif>
            <x-lucide name="house" class="size-6" /> {{ __('Accueil') }}
        </a>
        <a href="{{ lroute('services.index') }}" class="{{ $tab(request()->routeIs($locale.'.services.*')) }}" @if (request()->routeIs($locale.'.services.*')) aria-current="page" @endif>
            <x-lucide name="layout-grid" class="size-6" /> {{ __('Services') }}
        </a>
        <a href="{{ lroute('quote.create') }}" class="flex flex-1 flex-col items-center justify-end gap-1 pb-2 text-[11px] font-semibold text-deep no-underline" @if (request()->routeIs($locale.'.quote.*')) aria-current="page" @endif>
            <span class="-mt-7 flex size-14 items-center justify-center rounded-full border-4 border-white bg-deep text-white shadow-card transition active:scale-95">
                <x-lucide name="file-text" class="size-6" />
            </span>
            {{ __('Devis') }}
        </a>
        @if ($tabPhone)
            <a href="{{ phone_href($tabPhone) }}" class="{{ $tab(false) }}">
                <x-lucide name="phone" class="size-6" /> {{ __('Appeler') }}
            </a>
        @endif
        @if ($tabWa)
            <button type="button" @click="$dispatch('open-whatsapp')" class="{{ $tab(false) }} relative">
                <span class="relative">
                    {!! \App\Support\WhatsAppButton::icon('size-6 fill-[#189D4B]') !!}
                    <span x-show="unread" x-cloak class="absolute -top-1 -right-1.5 size-2.5 rounded-full border-2 border-white bg-danger" aria-hidden="true"></span>
                </span>
                WhatsApp
            </button>
        @endif
    </div>
</nav>
