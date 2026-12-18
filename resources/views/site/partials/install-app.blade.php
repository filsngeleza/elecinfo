{{-- Invitation à installer le site comme application (PWA) : un clic sur « Installer » suffit sur les navigateurs
     qui le permettent (Chrome, Edge, Samsung Internet, Opera : Android, Windows, Mac, Linux, Chromebook).
     iPhone, iPad et Safari sur Mac : Apple n'autorise pas l'installation automatique, on montre le geste à faire.
     Logique : resources/js/install.js. Lien permanent dans le pied de page. --}}
<div x-data="installApp()" @install-app.window="show()" x-show="open" x-cloak
     x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-y-4 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
     x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="opacity-100" x-transition:leave-end="translate-y-4 opacity-0"
     class="fixed inset-x-3 bottom-[calc(4.75rem+env(safe-area-inset-bottom))] z-40 mx-auto max-w-md md:inset-x-auto md:bottom-6 md:left-6 md:w-[380px]"
     role="dialog" aria-labelledby="install-title" aria-describedby="install-text" data-install-app>
    <div class="rounded-2xl border border-line bg-white p-4 shadow-card">
        <div class="flex items-start gap-3">
            <img src="{{ asset('icons/pwa-icon_192px.png') }}" alt="" width="48" height="48" class="size-12 shrink-0 rounded-xl shadow-sm">
            <div class="min-w-0 flex-1">
                <p id="install-title" class="font-display text-[16px] leading-tight font-bold text-navy">{{ __('Installer l\'application ELECINFO') }}</p>
                <p id="install-text" class="mt-1 text-[13.5px] leading-snug text-steel">{{ __('Accès direct depuis votre écran d\'accueil ou votre bureau, plein écran, sans passer par un magasin d\'applications.') }}</p>
            </div>
            <button type="button" @click="later()" class="-mt-1 -mr-1 inline-flex size-9 shrink-0 items-center justify-center rounded-full text-steel transition hover:bg-mist hover:text-navy" aria-label="{{ __('Fermer') }}">
                <x-lucide name="x" class="size-5" />
            </button>
        </div>

        {{-- iPhone / iPad --}}
        <ol x-show="help && mode === 'ios'" x-cloak class="mt-3 space-y-2 rounded-xl bg-mist px-4 py-3 text-[14px] leading-snug text-navy">
            <li class="flex gap-2"><span class="font-bold text-deep">1.</span><span>{{ __('Touchez') }} <x-lucide name="share" class="inline size-5 align-[-4px] text-[#007AFF]" /> <strong>{{ __('Partager') }}</strong> {{ __('dans la barre du navigateur.') }}</span></li>
            <li class="flex gap-2"><span class="font-bold text-deep">2.</span><span>{{ __('Choisissez') }} <x-lucide name="square-plus" class="inline size-5 align-[-4px]" /> <strong>{{ __('Sur l\'écran d\'accueil') }}</strong>.</span></li>
        </ol>
        {{-- Safari sur Mac --}}
        <p x-show="help && mode === 'mac-safari'" x-cloak class="mt-3 rounded-xl bg-mist px-4 py-3 text-[14px] leading-snug text-navy">
            {!! __('Dans la barre des menus de Safari, choisissez <strong>Fichier</strong> puis <strong>Ajouter au Dock</strong>.') !!}
        </p>

        <div class="mt-3 flex gap-2" x-show="! help">
            <button type="button" @click="install()" class="btn-primary btn-sm flex-1 justify-center">
                <x-lucide name="download" class="size-4" /> {{ __('Installer') }}
            </button>
            <button type="button" @click="later()" class="btn-secondary btn-sm">{{ __('Plus tard') }}</button>
        </div>
        <div class="mt-3 flex justify-end" x-show="help" x-cloak>
            <button type="button" @click="later()" class="btn-secondary btn-sm">{{ __('J\'ai compris') }}</button>
        </div>
    </div>
</div>
