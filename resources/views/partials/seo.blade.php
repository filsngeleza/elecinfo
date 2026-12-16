@php
    $locale = app()->getLocale();
    $siteName = 'ELECINFO';
    $pageTitle = trim($title ?? '') !== '' ? $title.' · '.$siteName : $siteName.' · '.company('tagline.'.$locale);
    $desc = $description ?? __('ELECINFO, Kinshasa : installations électriques, énergie solaire, informatique, électronique et maintenance. Étude, installation et suivi par un seul interlocuteur.');
    $alternates = alternate_urls();
    $canonical = $canonical ?? ($alternates[$locale] ?? url()->current());
    $ogImage = $ogImage ?? asset('icons/pwa-icon_512px.png');
@endphp
<title>{{ $pageTitle }}</title>
<meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags($desc), 160) }}">
<link rel="canonical" href="{{ $canonical }}">
@foreach ($alternates as $l => $href)
    <link rel="alternate" hreflang="{{ $l }}" href="{{ $href }}">
@endforeach
<link rel="alternate" hreflang="x-default" href="{{ $alternates['fr'] ?? url('/') }}">
@if (! empty($noindex) || ! app()->isProduction())
    <meta name="robots" content="noindex, nofollow">
@endif
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:locale" content="{{ $locale === 'fr' ? 'fr_CD' : 'en_US' }}">
<meta property="og:type" content="{{ $ogType ?? 'website' }}">
<meta property="og:title" content="{{ $pageTitle }}">
<meta property="og:description" content="{{ \Illuminate\Support\Str::limit(strip_tags($desc), 200) }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:image" content="{{ $ogImage }}">
<meta name="twitter:card" content="summary_large_image">
