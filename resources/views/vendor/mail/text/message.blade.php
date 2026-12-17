@php($c = company())
@php($loc = app()->getLocale())
<x-mail::layout>
    {{-- Bandeau --}}
    <x-slot:header>
        <x-mail::header :url="config('app.url')">
            ELECINFO · {{ __('Énergie · Électricité · Technologies') }}
        </x-mail::header>
    </x-slot:header>

    {{-- Corps --}}
    {{ $slot }}

    {{-- Sous-texte --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Pied de page --}}
    <x-slot:footer>
        <x-mail::footer>
            --
            {{ $c['name'] ?? 'ELECINFO' }} · {{ $c['tagline'][$loc] ?? $c['tagline']['fr'] ?? '' }}
            {{ $c['address'] ?? '' }}, {{ $c['city'] ?? 'Kinshasa' }}, {{ __('RD Congo') }}
            {{ implode(' · ', $c['phones'] ?? []) }}@if (! empty($c['email'])) · {{ $c['email'] }}@endif

            {{ rtrim($c['website'] ?? config('app.url'), '/') }}
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
