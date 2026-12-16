<section class="on-dark relative overflow-hidden bg-depth text-white" aria-labelledby="cta-title">
    <div class="bg-circuit absolute inset-0 opacity-50" aria-hidden="true"></div>
    <div class="wrap relative flex flex-col gap-8 py-16 lg:flex-row lg:items-center lg:justify-between">
        <div class="max-w-2xl">
            <h2 id="cta-title" class="h-section text-white">{{ $ctaTitle ?? __('Parlons de votre projet') }}</h2>
            <p class="mt-3 text-lg text-white/85">{{ $ctaText ?? __('Décrivez votre besoin en quelques minutes. Un technicien vous rappelle sous 24 heures ouvrées pour organiser la visite.') }}</p>
        </div>
        <div class="flex shrink-0 flex-wrap gap-3">
            <a href="{{ $ctaUrl ?? lroute('quote.create') }}" class="btn bg-white text-deep hover:bg-mist">{{ $ctaLabel ?? __('Demander un devis') }}</a>
            <a href="{{ lroute('contact') }}" class="btn-ghost-light">{{ __('Nous contacter') }}</a>
        </div>
    </div>
</section>
