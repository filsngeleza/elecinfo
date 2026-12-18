{{-- Fenêtre de discussion WhatsApp : bienvenue, messages rapides, saisie libre puis ouverture de WhatsApp avec le message.
     Réglages : back-office, « Site web > Bouton WhatsApp » ; numéros : « Paramètres > Coordonnées ».
     Aucune donnée n'est envoyée au site : le message part directement dans WhatsApp. --}}
@php
    $wa = \App\Support\WhatsAppButton::forView($title ?? null);
@endphp
@if ($wa)
    <div x-data="{
            open: false,
            unread: false,
            text: @js($wa['message']),
            picked: null,
            key: 'elecinfo-wa-seen',
            init() {
                @if ($wa['notify'])
                if (sessionStorage.getItem(this.key)) return;
                setTimeout(() => { if (! this.open) { this.unread = true; this.$dispatch('whatsapp-unread', true); } }, {{ $wa['delay'] * 1000 }});
                @endif
            },
            toggle() { this.open ? this.close() : this.show(); },
            phone() { return window.matchMedia('(max-width: 767px)').matches; },
            show() {
                this.open = true; this.unread = false; this.$dispatch('whatsapp-unread', false);
                try { sessionStorage.setItem(this.key, '1'); } catch (e) {}
                // Téléphone : fenêtre en bas d'écran, page figée, pas de clavier ouvert d'office.
                if (this.phone()) { document.documentElement.style.overflow = 'hidden'; this.$nextTick(() => this.$refs.closer?.focus()); }
                else this.$nextTick(() => this.$refs.input?.focus());
            },
            close() { this.open = false; document.documentElement.style.overflow = ''; this.$nextTick(() => this.$refs.launcher?.focus()); },
            pick(i, msg) { this.picked = i; this.text = msg; if (! this.phone()) this.$nextTick(() => this.$refs.input?.focus()); },
            send() {
                const msg = this.text.trim();
                if (! msg) { this.$refs.input?.focus(); return; }
                window.open('https://wa.me/{{ $wa['number'] }}?text=' + encodeURIComponent(msg), '_blank', 'noopener');
            }
        }"
        @keydown.escape.window="open && close()" @open-whatsapp.window="show()"
        :class="open ? 'z-50' : 'z-40'"
        class="fixed right-3 flex flex-col items-end gap-3 sm:right-6"
        style="bottom: max(1rem, env(safe-area-inset-bottom))"
        data-whatsapp>

        {{-- Téléphone : voile derrière la fenêtre --}}
        <div x-show="open" x-cloak x-transition.opacity @click="close()" class="fixed inset-0 z-40 bg-navy/55 md:hidden" aria-hidden="true"></div>

        <div x-show="open" x-cloak
             x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-3 scale-95 opacity-0" x-transition:enter-end="translate-y-0 scale-100 opacity-100"
             x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="opacity-100" x-transition:leave-end="translate-y-3 opacity-0"
             class="fixed inset-x-0 bottom-0 z-50 flex max-h-[88dvh] w-full flex-col overflow-hidden rounded-t-3xl bg-white pb-[env(safe-area-inset-bottom)] shadow-card md:static md:z-auto md:max-h-[min(640px,calc(100dvh-6.5rem))] md:w-[min(calc(100vw-1.5rem),370px)] md:origin-bottom-right md:rounded-2xl md:border md:border-line md:pb-0"
             role="dialog" aria-modal="false" aria-labelledby="wa-chat-title">

            {{-- En-tête --}}
            <div class="bg-night relative flex items-center gap-3 px-4 pt-5 pb-3.5 text-white md:pt-3.5">
                <span class="absolute top-2 left-1/2 h-1 w-10 -translate-x-1/2 rounded-full bg-white/30 md:hidden" aria-hidden="true"></span>
                <span class="relative shrink-0">
                    <span class="flex size-12 items-center justify-center rounded-full bg-white p-2 ring-2 ring-white/20">
                        <img src="{{ asset('brand/elecinfo_symbole_couleur.svg') }}" alt="" class="size-full" width="32" height="32">
                    </span>
                    <span class="absolute right-0 bottom-0 size-3.5 rounded-full border-2 border-navy bg-leaf" aria-hidden="true"></span>
                </span>
                <span class="min-w-0 flex-1">
                    <span id="wa-chat-title" class="block font-display text-[17px] leading-tight font-bold">ELECINFO</span>
                    <span class="block text-[13px] leading-snug text-white/75">{{ $wa['status'] }}</span>
                </span>
                @if ($wa['phone'])
                    <a href="tel:{{ $wa['phone'] }}" class="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-white/12 text-white no-underline transition hover:bg-white/25" aria-label="{{ __('Nous appeler') }}">
                        <x-lucide name="phone" class="size-[18px]" />
                    </a>
                @endif
                <button type="button" x-ref="closer" @click="close()" class="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-white/12 text-white transition hover:bg-white/25" aria-label="{{ __('Fermer') }}">
                    <x-lucide name="x" class="size-5" />
                </button>
            </div>

            {{-- Conversation --}}
            <div class="flex-1 space-y-4 overflow-y-auto bg-mist px-4 py-5">
                <div class="flex items-end gap-2">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-white p-1.5 shadow-sm" aria-hidden="true">
                        <img src="{{ asset('brand/elecinfo_symbole_couleur.svg') }}" alt="" class="size-full" width="20" height="20">
                    </span>
                    <div class="max-w-[85%] rounded-2xl rounded-bl-sm bg-white px-4 py-3 text-[15px] leading-snug text-navy shadow-sm">
                        <p class="whitespace-pre-line">{!! str_replace('ELECINFO', '<strong class="text-energy">ELECINFO</strong>', e($wa['greeting'])) !!}</p>
                        <p class="mt-1.5 text-right text-[12px] text-steel">{{ __('Équipe ELECINFO') }}</p>
                    </div>
                </div>

                @if ($wa['quick'])
                    <div class="flex flex-col items-start gap-2 pl-10" role="group" aria-label="{{ __('Messages rapides') }}">
                        @foreach ($wa['quick'] as $i => $q)
                            <button type="button" @click="pick({{ $i }}, @js($q))" title="{{ $q }}"
                                    :class="picked === {{ $i }} ? 'border-deep bg-deep/8 text-deep' : 'border-line bg-white text-navy hover:border-deep/50'"
                                    :aria-pressed="picked === {{ $i }}"
                                    class="line-clamp-2 max-w-full rounded-2xl border px-4 py-2.5 text-left text-[15px] leading-snug font-medium transition md:px-3.5 md:py-1.5 md:text-[13.5px]">
                                {{ $q }}
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Saisie --}}
            <form @submit.prevent="send()" class="flex items-end gap-2 border-t border-line bg-white px-3 py-3" data-no-lock>
                <label for="wa-chat-input" class="sr-only">{{ __('Votre message') }}</label>
                <textarea id="wa-chat-input" x-ref="input" x-model="text" rows="2" maxlength="1000"
                          @keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); send(); }"
                          class="max-h-32 min-h-12 flex-1 resize-none rounded-xl border border-line bg-mist px-3.5 py-2.5 text-[15px] leading-snug text-navy focus:border-deep focus:bg-white focus:outline-none"
                          placeholder="{{ __('Écrivez votre message…') }}"></textarea>
                <button type="submit" class="inline-flex size-12 shrink-0 items-center justify-center rounded-full bg-[#189D4B] text-white shadow-sm transition hover:bg-[#168A40] disabled:opacity-50"
                        :disabled="! text.trim()" aria-label="{{ __('Envoyer sur WhatsApp') }}">
                    <x-lucide name="send-horizontal" class="size-5" />
                </button>
            </form>
            <p class="border-t border-line/60 bg-white pb-2.5 text-center text-[11.5px] text-steel">
                {{ __('Propulsé par WhatsApp') }} · ELECINFO{{ $wa['city'] ? ' '.$wa['city'] : '' }}
            </p>
        </div>

        {{-- Bouton flottant (tablette et ordinateur ; sur téléphone : barre d'onglets en bas) --}}
        <button type="button" x-ref="launcher" @click="toggle()" :aria-expanded="open.toString()"
                class="relative hidden md:inline-flex size-14 items-center justify-center rounded-full bg-[#189D4B] text-white shadow-card transition hover:scale-105 hover:bg-[#168A40]"
                aria-label="{{ __('Nous écrire sur WhatsApp') }}">
            <span x-show="! open" class="absolute inset-0 -z-10 animate-ping rounded-full bg-[#189D4B]/40 [animation-iteration-count:3] motion-reduce:hidden" aria-hidden="true"></span>
            <span x-show="! open" class="inline-flex">{!! \App\Support\WhatsAppButton::icon('size-7 fill-current') !!}</span>
            <span x-show="open" x-cloak class="inline-flex"><x-lucide name="x" class="size-7" /></span>
            <span x-show="unread && ! open" x-cloak x-transition.scale
                  class="absolute -top-1 -right-1 flex size-5 items-center justify-center rounded-full border-2 border-white bg-danger text-[11px] font-bold text-white"
                  aria-label="{{ __('1 nouveau message') }}">1</span>
        </button>
        {{-- Lien direct sans JavaScript --}}
        <noscript><a href="{{ $wa['url'] }}" target="_blank" rel="noopener" class="sr-only">{{ __('Nous écrire sur WhatsApp') }}</a></noscript>
    </div>
@endif
