@php
    $locale = app()->getLocale();
    $siteName = 'ELECINFO';
    $pageTitle = trim($title ?? '') !== '' ? $title.' · '.$siteName : __('ELECINFO Kinshasa · Électricité, solaire et informatique');
    $desc = trim(strip_tags((string) ($description ?? ''))) ?: __('ELECINFO, Kinshasa : installations électriques, énergie solaire, informatique, électronique et maintenance. Étude, installation et suivi par un seul interlocuteur.');
    $alternates = alternate_urls();
    $canonical = $canonical ?? ($alternates[$locale] ?? url()->current());
    $ogImage = $ogImage ?? asset('brand/elecinfo_partage_'.$locale.'_1200x630.jpg');
@endphp
<title>{{ $pageTitle }}</title>
<meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags($desc), 158, '…', preserveWords: true) }}">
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
@if (str_ends_with($ogImage, '_1200x630.jpg'))
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="{{ $siteName }} · {{ company('tagline.'.$locale) }}">
@endif
@foreach ($alternates as $l => $href)
@if ($l !== $locale)
<meta property="og:locale:alternate" content="{{ $l === 'fr' ? 'fr_CD' : 'en_US' }}">
@endif
@endforeach
<meta name="twitter:card" content="summary_large_image">
@if ($v = config('services.site_verification.google'))
<meta name="google-site-verification" content="{{ $v }}">
@endif
@if ($v = config('services.site_verification.bing'))
<meta name="msvalidate.01" content="{{ $v }}">
@endif
