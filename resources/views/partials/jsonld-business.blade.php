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
        'image' => asset('icons/pwa-icon_512px.png'),
        'email' => $c['email'],
        'telephone' => $c['phones'][0] ?? null,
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
