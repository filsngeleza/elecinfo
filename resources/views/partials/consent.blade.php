{{-- Bannière de consentement : affichée uniquement si un outil de mesure d'audience est configuré (ENF-SEO-02).
     Aucun traceur non essentiel n'est chargé avant l'accord explicite. --}}
@if (config('services.analytics.plausible_domain') || config('services.analytics.ga4_id'))
    <div x-data="consent()" data-consent x-cloak x-show="pending" class="fixed inset-x-3 bottom-[calc(4.75rem+env(safe-area-inset-bottom))] z-50 md:bottom-3 mx-auto max-w-2xl rounded-lg border border-line bg-white p-5 shadow-card sm:inset-x-6" role="dialog" aria-live="polite" aria-label="{{ __('Mesure d\'audience') }}">
        <p class="text-[15px] text-navy">{{ __('Nous aimerions mesurer la fréquentation du site pour l\'améliorer. Aucun cookie publicitaire n\'est utilisé.') }}
            <a href="{{ lroute('cookies') }}">{{ __('En savoir plus') }}</a></p>
        <div class="mt-4 flex flex-wrap gap-2">
            <button type="button" class="btn-primary btn-sm" @click="decide(true)">{{ __('Accepter') }}</button>
            <button type="button" class="btn-secondary btn-sm" @click="decide(false)">{{ __('Refuser') }}</button>
        </div>
    </div>
    <script>
        window.ELECINFO_ANALYTICS = @json(['plausible' => config('services.analytics.plausible_domain'), 'ga4' => config('services.analytics.ga4_id')]);
    </script>
@endif
