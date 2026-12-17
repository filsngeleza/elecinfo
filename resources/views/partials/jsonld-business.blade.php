@php
    $c = company();
    $ld = [
        '@context' => 'https://schema.org',
        '@type' => ['LocalBusiness', 'ElectricalContractor'],
        '@id' => url('/').'#organisation',
        'name' => 'ELECINFO',
        'slogan' => $c['tagline'][app()->getLocale()] ?? null,
        'url' => url('/'),
        'logo' => asset('icons/pwa-icon_512px.png'),
        'image' => asset('brand/elecinfo_partage_'.(app()->getLocale() === 'en' ? 'en' : 'fr').'_1200x630.jpg'),
        'email' => $c['email'],
        'telephone' => $c['phones'][0] ?? null,
        'contactPoint' => collect($c['phones'] ?? [])->map(fn ($p) => ['@type' => 'ContactPoint', 'telephone' => $p, 'contactType' => 'customer service', 'areaServed' => 'CD', 'availableLanguage' => ['French', 'English']])->values()->all(),
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => $c['address'],
            'addressLocality' => $c['city'],
            'addressCountry' => $c['country_code'],
        ],
        'areaServed' => ['@type' => 'City', 'name' => 'Kinshasa'],
        'knowsAbout' => collect(config('elecinfo.domains'))->map(fn ($d) => $d[app()->getLocale()])->values()->all(),
    ];
@endphp
<script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@if (request()->routeIs('fr.home', 'en.home'))
{{-- Site web (nom affiché par Google dans les résultats) --}}
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'WebSite', '@id' => url('/').'#site', 'name' => 'ELECINFO', 'url' => lroute('home'), 'inLanguage' => app()->getLocale(), 'publisher' => ['@id' => url('/').'#organisation']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endif
