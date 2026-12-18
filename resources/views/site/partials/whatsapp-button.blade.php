{{-- Fenêtre de discussion WhatsApp : bienvenue, messages rapides, saisie libre puis ouverture de WhatsApp avec le message.
     Réglages : back-office, « Site web > Bouton WhatsApp » ; numéros : « Paramètres > Coordonnées ».
     Aucune donnée n'est envoyée au site : le message part directement dans WhatsApp. --}}
@php
    $wa = \App\Support\WhatsAppButton::forView($title ?? null);
    $waIcon = fn (string $class) => '<svg viewBox="0 0 24 24" class="'.$class.'" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>';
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
                setTimeout(() => { if (! this.open) this.unread = true; }, {{ $wa['delay'] * 1000 }});
                @endif
            },
            toggle() { this.open ? this.close() : this.show(); },
            show() {
                this.open = true; this.unread = false;
                try { sessionStorage.setItem(this.key, '1'); } catch (e) {}
                this.$nextTick(() => this.$refs.input?.focus());
            },
            close() { this.open = false; this.$nextTick(() => this.$refs.launcher?.focus()); },
            pick(i, msg) { this.picked = i; this.text = msg; this.$nextTick(() => this.$refs.input?.focus()); },
            send() {
                const msg = this.text.trim();
                if (! msg) { this.$refs.input?.focus(); return; }
                window.open('https://wa.me/{{ $wa['number'] }}?text=' + encodeURIComponent(msg), '_blank', 'noopener');
            }
        }"
        @keydown.escape.window="open && close()"
        class="fixed right-3 z-40 flex flex-col items-end gap-3 sm:right-6"
        style="bottom: max(1rem, env(safe-area-inset-bottom))"
        data-whatsapp>

        <div x-show="open" x-cloak
             x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-3 scale-95 opacity-0" x-transition:enter-end="translate-y-0 scale-100 opacity-100"
             x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="opacity-100" x-transition:leave-end="translate-y-3 opacity-0"
             class="flex max-h-[min(640px,calc(100dvh-6.5rem))] w-[min(calc(100vw-1.5rem),370px)] origin-bottom-right flex-col overflow-hidden rounded-2xl border border-line bg-white shadow-card"
             role="dialog" aria-modal="false" aria-labelledby="wa-chat-title">

            {{-- En-tête --}}
            <div class="bg-night flex items-center gap-3 px-4 py-3.5 text-white">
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
                <button type="button" @click="close()" class="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-white/12 text-white transition hover:bg-white/25" aria-label="{{ __('Fermer') }}">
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
                                    class="line-clamp-2 max-w-full rounded-2xl border px-3.5 py-1.5 text-left text-[13.5px] leading-snug font-medium transition">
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

        {{-- Bouton flottant --}}
        <button type="button" x-ref="launcher" @click="toggle()" :aria-expanded="open.toString()"
                class="relative inline-flex size-14 items-center justify-center rounded-full bg-[#189D4B] text-white shadow-card transition hover:scale-105 hover:bg-[#168A40]"
                aria-label="{{ __('Nous écrire sur WhatsApp') }}">
            <span x-show="! open" class="absolute inset-0 -z-10 animate-ping rounded-full bg-[#189D4B]/40 [animation-iteration-count:3] motion-reduce:hidden" aria-hidden="true"></span>
            <span x-show="! open" class="inline-flex">{!! $waIcon('size-7 fill-current') !!}</span>
            <span x-show="open" x-cloak class="inline-flex"><x-lucide name="x" class="size-7" /></span>
            <span x-show="unread && ! open" x-cloak x-transition.scale
                  class="absolute -top-1 -right-1 flex size-5 items-center justify-center rounded-full border-2 border-white bg-danger text-[11px] font-bold text-white"
                  aria-label="{{ __('1 nouveau message') }}">1</span>
        </button>
        {{-- Lien direct sans JavaScript --}}
        <noscript><a href="{{ $wa['url'] }}" target="_blank" rel="noopener" class="sr-only">{{ __('Nous écrire sur WhatsApp') }}</a></noscript>
    </div>
@endif
