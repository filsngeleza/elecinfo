@php $c = company(); $locale = app()->getLocale(); $credit = settings('credit'); @endphp
<footer class="on-dark relative mt-auto overflow-hidden bg-navy text-[#A9B6BC]">
    <div class="h-0.5 bg-energy"></div>
    <div class="wrap grid gap-10 py-14 md:grid-cols-2 lg:grid-cols-12">
        <div class="lg:col-span-4">
            <img src="{{ asset('brand/elecinfo_logo-principal-horizontal_fond-sombre.svg') }}" alt="ELECINFO, {{ $c['descriptor'][$locale] }}" width="230" height="61" class="h-14 w-auto" loading="lazy">
            <p class="mt-5 max-w-sm text-[15px] leading-relaxed">{{ __('Électricité, énergie solaire, informatique et électronique à Kinshasa. Un seul interlocuteur, de l\'étude à la maintenance.') }}</p>
            <form method="post" action="{{ lroute('newsletter.subscribe') }}" class="mt-6 max-w-sm">
                @csrf
                <label for="nl-email" class="mb-2 block text-sm font-semibold text-white">{{ __('Recevoir nos conseils (1 e-mail par mois)') }}</label>
                <div class="flex gap-2">
                    <input id="nl-email" type="email" name="email" required autocomplete="email" placeholder="{{ __('votre@email.com') }}" class="input border-white/20 bg-white/5 text-white placeholder:text-white/40">
                    <input type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">
                    <button class="btn shrink-0 bg-leaf text-navy hover:bg-lime" type="submit">{{ __('S\'inscrire') }}</button>
                </div>
                <label class="mt-2 flex items-start gap-2 text-[13px]">
                    <input type="checkbox" name="consent" value="1" required class="mt-0.5 size-4 accent-leaf">
                    <span>{{ __('J\'accepte de recevoir la lettre d\'information. Désinscription en un clic.') }}</span>
                </label>
            </form>
        </div>
        <div class="lg:col-span-2">
            <h2 class="font-display text-sm font-semibold tracking-wider text-white uppercase">{{ __('Services') }}</h2>
            <ul class="mt-4 space-y-2.5 text-[15px]">
                @foreach (\App\Support\SiteData::services() as $s)
                    <li><a href="{{ lroute('services.show', $s->slugFor()) }}" class="text-[#A9B6BC] no-underline hover:text-white">{{ domain_label($s->domain, true) }}</a></li>
                @endforeach
            </ul>
        </div>
        <div class="lg:col-span-3">
            <h2 class="font-display text-sm font-semibold tracking-wider text-white uppercase">{{ __('Assistance') }}</h2>
            <ul class="mt-4 space-y-2.5 text-[15px]">
                @foreach ([['quote.create', __('Demande de devis')], ['intervention.create', __('Demande d\'intervention')], ['simulator', __('Simulateur solaire')], ['contracts', __('Contrats de maintenance')], ['faq', __('Questions fréquentes')], ['login', __('Espace client')]] as [$r, $label])
                    <li><a href="{{ lroute($r) }}" class="text-[#A9B6BC] no-underline hover:text-white">{{ $label }}</a></li>
                @endforeach
            </ul>
            <h2 class="mt-8 font-display text-sm font-semibold tracking-wider text-white uppercase">{{ __('L\'entreprise') }}</h2>
            <ul class="mt-4 space-y-2.5 text-[15px]">
                @foreach ([['about', __('À propos')], ['realisations.index', __('Réalisations')], ['projects.index', __('Projets')], ['partners', __('Partenaires')], ['blog.index', __('Actualités')], ['careers.index', __('Carrières')]] as [$r, $label])
                    <li><a href="{{ lroute($r) }}" class="text-[#A9B6BC] no-underline hover:text-white">{{ $label }}</a></li>
                @endforeach
            </ul>
        </div>
        <div class="lg:col-span-3">
            <h2 class="font-display text-sm font-semibold tracking-wider text-white uppercase">{{ __('Nous joindre') }}</h2>
            <address class="mt-4 space-y-3 text-[15px] not-italic">
                <p class="flex gap-2.5"><x-lucide name="map-pin" class="mt-0.5 size-4 shrink-0 text-leaf" /><span>{{ $c['address'] }}<br>{{ $c['city'] }}, RD Congo</span></p>
                @foreach ($c['phones'] as $p)
                    <p class="flex gap-2.5"><x-lucide name="phone" class="mt-0.5 size-4 shrink-0 text-leaf" /><a href="{{ phone_href($p) }}" class="text-[#A9B6BC] no-underline hover:text-white">{{ $p }}</a></p>
                @endforeach
                <p class="flex gap-2.5"><x-lucide name="mail" class="mt-0.5 size-4 shrink-0 text-leaf" /><span class="flex flex-col gap-2"><a href="mailto:{{ $c['email'] }}" class="inline-block py-1 text-[#A9B6BC] no-underline hover:text-white">{{ $c['email'] }}</a>@if (! empty($c['email_alt']))<a href="mailto:{{ $c['email_alt'] }}" class="inline-block py-1 text-[#A9B6BC] no-underline hover:text-white">{{ $c['email_alt'] }}</a>@endif</span></p>
                <p class="flex gap-2.5"><x-lucide name="clock" class="mt-0.5 size-4 shrink-0 text-leaf" /><span>{{ $c['opening_hours'][$locale] }}</span></p>
            </address>
        </div>
    </div>
    <div class="border-t border-white/10">
        <div class="wrap flex flex-col gap-3 py-5 text-[13px] sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <p>© {{ now()->year }} ELECINFO · {{ $c['tagline'][$locale] }}</p>
                @unless ($credit['hidden'])
                    <p data-credit>{{ $credit['label_'.$locale] }} <a href="{{ $credit['url'] }}" target="_blank" rel="noopener" class="font-semibold text-white no-underline hover:text-leaf">{{ $credit['name'] }}</a></p>
                @endunless
            </div>
            <nav class="flex flex-wrap gap-x-5 gap-y-2" aria-label="{{ __('Informations légales') }}">
                @foreach ([['legal', __('Mentions légales')], ['privacy', __('Confidentialité')], ['terms', __('Conditions générales')], ['cookies', __('Cookies')], ['mail', __('Messagerie')]] as [$r, $label])
                    <a href="{{ lroute($r) }}" class="text-[#A9B6BC] no-underline hover:text-white">{{ $label }}</a>
                @endforeach
                <button type="button" x-data="{ can: false }" x-show="can" x-cloak @elecinfo-install-state.window="can = $event.detail"
                        @click="$dispatch('install-app')" class="inline-flex items-center gap-1.5 text-[#A9B6BC] hover:text-white" data-install-link>
                    <x-lucide name="download" class="size-3.5" /> {{ __('Installer l\'application') }}
                </button>
            </nav>
        </div>
    </div>
</footer>
