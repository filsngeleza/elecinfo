<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="scroll-pt-24">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0B5E33">
    @include('partials.seo', ['title' => $title ?? null, 'description' => $description ?? null, 'noindex' => $noindex ?? false])
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ asset('icons/favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon_180px.png') }}">
    <link rel="manifest" href="{{ route('manifest') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.jsonld-business')
    @stack('head')
</head>
<body class="flex min-h-dvh flex-col">
    <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2">{{ __('Aller au contenu') }}</a>

    @if (config('app.preview_banner'))
        <div class="bg-signal px-4 py-1.5 text-center text-[13px] font-semibold text-navy" role="note">
            {{ __('Version de préproduction : les contenus sont en cours de validation par la direction d\'ELECINFO.') }}
        </div>
    @endif

    @include('partials.header')

    <main id="contenu" class="flex-1" tabindex="-1">
        @if (session('status'))
            <div class="wrap pt-6">
                <div class="flex items-start gap-3 rounded-md border border-deep/30 bg-deep/5 px-4 py-3 text-[15px] text-deep" role="status">
                    <x-lucide name="circle-check" class="mt-0.5 size-5 shrink-0" />
                    <p>{{ session('status') }}</p>
                </div>
            </div>
        @endif
        @yield('content')
    </main>

    @include('partials.footer')

    @php $wa = preg_replace('/\D+/', '', (string) company('whatsapp')); @endphp
    @if ($wa)
        <a href="https://wa.me/{{ $wa }}?text={{ rawurlencode(__('Bonjour ELECINFO, ')) }}" target="_blank" rel="noopener"
           class="fixed right-4 bottom-4 z-40 inline-flex size-14 items-center justify-center rounded-full bg-[#1F7A43] text-white shadow-card transition hover:scale-105 sm:right-6 sm:bottom-6"
           aria-label="{{ __('Nous écrire sur WhatsApp') }}">
            <x-lucide name="message-circle" class="size-7" />
        </a>
    @endif

    @if (\App\Ai\SiteAssistant::enabled()) @include('partials.assistant') @endif
    @include('partials.consent')
    @stack('scripts')
</body>
</html>
