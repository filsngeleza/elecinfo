{{-- Assistant du site (M19) : réponses tirées des contenus publiés uniquement, sinon orientation vers un conseiller. --}}
<div x-data="{
        open: false, q: '', busy: false, reply: null, error: false,
        async ask() {
            if (this.q.trim().length < 3 || this.busy) return;
            this.busy = true; this.error = false;
            try {
                const r = await fetch('{{ lroute('assistant.ask') }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }, body: JSON.stringify({ question: this.q }) });
                if (! r.ok) throw new Error();
                this.reply = await r.json();
            } catch (e) { this.error = true; }
            this.busy = false;
        }
    }" class="fixed bottom-[calc(5rem+env(safe-area-inset-bottom))] left-4 z-40 md:bottom-6 md:left-6">
    <button type="button" x-show="! open" @click="open = true" class="inline-flex items-center gap-2 rounded-full bg-deep px-4 py-3 font-semibold text-white shadow-card" aria-label="{{ __('Poser une question') }}">
        <x-lucide name="circle-help" class="size-5" /> {{ __('Une question ?') }}
    </button>
    <div x-show="open" x-cloak class="card w-[min(92vw,380px)] p-4" role="dialog" aria-label="{{ __('Assistant ELECINFO') }}">
        <div class="flex items-center justify-between">
            <p class="font-bold">{{ __('Assistant ELECINFO') }}</p>
            <button type="button" @click="open = false" class="text-steel" aria-label="{{ __('Fermer') }}"><x-lucide name="x" class="size-5" /></button>
        </div>
        <p class="mt-1 text-xs text-steel">{{ __('Réponses automatiques tirées des pages de notre site. Pour un avis personnalisé, contactez un conseiller.') }}</p>
        <form @submit.prevent="ask()" class="mt-3 flex gap-2">
            <label for="assistant-q" class="sr-only">{{ __('Votre question') }}</label>
            <input id="assistant-q" x-model="q" maxlength="500" class="input flex-1" placeholder="{{ __('Ex. : entretien de panneaux solaires') }}">
            <button class="btn-primary" type="submit" :disabled="busy">{{ __('Envoyer') }}</button>
        </form>
        <p x-show="error" class="mt-3 text-sm text-red-700">{{ __('Le service est momentanément indisponible. Contactez-nous directement.') }}</p>
        <template x-if="reply">
            <div class="mt-3 max-h-72 space-y-3 overflow-y-auto text-sm">
                <p x-text="reply.message"></p>
                <template x-for="r in reply.results" :key="r.url">
                    <a :href="r.url" class="block rounded-lg border border-mist p-2 no-underline hover:bg-mist"><span class="font-semibold" x-text="r.title"></span><span class="mt-1 block text-steel" x-text="r.excerpt"></span></a>
                </template>
                <p class="flex flex-wrap gap-3"><a :href="reply.human.contact">{{ __('Écrire à un conseiller') }}</a><template x-if="reply.human.phone"><a :href="'tel:' + reply.human.phone.replace(/\s/g, '')" x-text="reply.human.phone"></a></template></p>
            </div>
        </template>
    </div>
</div>
