{{-- Bouton WhatsApp flottant : message pré-rempli avec la page consultée et bulle d'invitation (une fois par visite).
     Réglages : back-office, « Site web > Bouton WhatsApp » ; numéro : « Paramètres > Coordonnées ». --}}
@php $wa = \App\Support\WhatsAppButton::forView($title ?? null); @endphp
@if ($wa)
    <div x-data="{
            bubble: false,
            key: 'elecinfo-wa-bubble',
            init() {
                @if ($wa['greeting'])
                if (sessionStorage.getItem(this.key)) return;
                setTimeout(() => { if (! document.querySelector('[data-popup-open]')) this.bubble = true; }, {{ $wa['delay'] * 1000 }});
                @endif
            },
            dismiss() { this.bubble = false; try { sessionStorage.setItem(this.key, '1'); } catch (e) {} }
        }"
        class="fixed right-4 z-40 flex flex-col items-end gap-3 sm:right-6"
        style="bottom: max(1rem, env(safe-area-inset-bottom))"
        data-whatsapp>
        @if ($wa['greeting'])
            <div x-show="bubble" x-cloak x-transition.opacity.scale.origin.bottom.right
                 class="relative w-[min(80vw,300px)] rounded-lg rounded-br-sm border border-line bg-white p-4 pr-9 text-[15px] text-navy shadow-card" role="status">
                <button type="button" @click="dismiss()" class="absolute top-2 right-2 inline-flex size-7 items-center justify-center rounded-full text-steel hover:bg-mist hover:text-navy" aria-label="{{ __('Fermer') }}">
                    <x-lucide name="x" class="size-4" />
                </button>
                <p class="flex items-center gap-2 text-[13px] font-semibold text-steel">
                    <span class="relative flex size-2.5"><span class="absolute inline-flex size-full animate-ping rounded-full bg-[#189D4B] opacity-60 motion-reduce:hidden"></span><span class="relative inline-flex size-2.5 rounded-full bg-[#189D4B]"></span></span>
                    ELECINFO · WhatsApp
                </p>
                <p class="mt-1.5">{{ $wa['greeting'] }}</p>
                <a href="{{ $wa['url'] }}" target="_blank" rel="noopener" @click="dismiss()" class="mt-3 inline-flex items-center gap-1.5 text-[14px] font-semibold text-deep">
                    {{ __('Démarrer la discussion') }} <x-lucide name="arrow-right" class="size-4" />
                </a>
            </div>
        @endif
        <a href="{{ $wa['url'] }}" target="_blank" rel="noopener" @click="dismiss()"
           class="group relative inline-flex h-14 items-center gap-0 rounded-full bg-[#189D4B] pr-[1.0625rem] pl-[1.0625rem] text-white no-underline shadow-card transition-all hover:bg-[#168A40] hover:gap-2 focus-visible:gap-2 sm:hover:pr-5 sm:focus-visible:pr-5"
           aria-label="{{ __('Nous écrire sur WhatsApp') }}">
            <span class="absolute inset-0 -z-10 animate-ping rounded-full bg-[#189D4B]/40 [animation-iteration-count:3] motion-reduce:hidden" aria-hidden="true"></span>
            <svg viewBox="0 0 24 24" class="size-[1.375rem] shrink-0 fill-current" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
            <span class="hidden max-w-0 overflow-hidden font-semibold whitespace-nowrap transition-all group-hover:max-w-40 group-focus-visible:max-w-40 sm:inline">{{ __('Écrire sur WhatsApp') }}</span>
        </a>
    </div>
@endif
