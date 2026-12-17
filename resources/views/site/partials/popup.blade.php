{{-- Pop-up publicitaire : géré dans le back-office (« Site web > Pop-up publicitaires »).
     Un seul à la fois ; fréquence par visiteur mémorisée dans le navigateur (aucun cookie). --}}
@php $popup = \App\Models\Popup::forPage(request()->routeIs('*.home')); @endphp
@if ($popup)
    @php
        $hours = \App\Models\Popup::HIDE_HOURS[$popup->frequency] ?? 24;
        $cta = $popup->tr('cta_label');
        $body = $popup->tr('body');
    @endphp
    <div x-data="{
            open: false,
            key: @js($popup->storageKey()),
            hours: {{ $hours }},
            store() { return this.hours === 0 ? sessionStorage : localStorage; },
            seen() {
                try { const v = Number(this.store().getItem(this.key)); return v && (this.hours === 0 || Date.now() - v < this.hours * 3600000); } catch (e) { return false; }
            },
            init() {
                if (this.seen()) return;
                setTimeout(() => this.show(), {{ max(0, (int) $popup->delay_seconds) * 1000 }});
            },
            show() {
                this.open = true;
                document.body.dataset.popupOpen = '1';
                try { this.store().setItem(this.key, String(Date.now())); } catch (e) {}
                const fd = new FormData(); fd.append('_token', @js(csrf_token()));
                navigator.sendBeacon?.(@js(route('popup.view', $popup)), fd);
                this.$nextTick(() => this.$refs.close?.focus());
            },
            close() { this.open = false; delete document.body.dataset.popupOpen; }
        }"
        x-show="open" x-cloak @keydown.escape.window="close()"
        class="fixed inset-0 z-[60] flex items-end justify-center p-3 sm:items-center sm:p-6" data-popup>
        <div x-show="open" x-transition.opacity class="absolute inset-0 bg-navy/60 backdrop-blur-[2px]" @click="close()" aria-hidden="true"></div>
        <div x-show="open" x-transition.scale.95.origin.bottom
             class="relative w-full max-w-md overflow-hidden rounded-xl bg-white shadow-card"
             role="dialog" aria-modal="true" aria-labelledby="popup-title" @if ($body) aria-describedby="popup-body" @endif>
            <button type="button" x-ref="close" @click="close()"
                    class="absolute top-3 right-3 z-10 inline-flex size-9 items-center justify-center rounded-full bg-white/90 text-navy shadow-sm hover:bg-white"
                    aria-label="{{ __('Fermer') }}">
                <x-lucide name="x" class="size-5" />
            </button>
            @if ($popup->image)
                <img src="{{ $popup->image->url(640) }}" srcset="{{ $popup->image->srcset() }}" sizes="(min-width: 480px) 448px, 100vw"
                     alt="{{ $popup->image->tr('alt') }}" class="aspect-[16/9] w-full object-cover">
            @else
                <div class="bg-depth h-2" aria-hidden="true"></div>
            @endif
            <div class="p-6">
                @if ($popup->is_demo)<x-demo-badge class="mb-3" />@endif
                <h2 id="popup-title" class="font-display text-2xl leading-tight font-bold text-navy">{{ $popup->tr('title') }}</h2>
                @if ($body)<p id="popup-body" class="mt-2 text-[15px] whitespace-pre-line text-steel">{{ $body }}</p>@endif
                <div class="mt-5 flex flex-wrap items-center gap-3">
                    @if ($popup->cta_url)
                        <a href="{{ $popup->trackedUrl() }}" class="btn-primary" @if (! str_starts_with($popup->cta_url, '/')) target="_blank" rel="noopener" @endif @click="close()">
                            {{ $cta ?: __('En savoir plus') }}
                        </a>
                    @endif
                    <button type="button" @click="close()" class="text-[15px] font-semibold text-steel hover:text-navy">{{ __('Plus tard') }}</button>
                </div>
            </div>
        </div>
    </div>
@endif
