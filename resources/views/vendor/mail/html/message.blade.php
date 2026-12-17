@php($c = company())
@php($loc = app()->getLocale())
<x-mail::layout>
{{-- Bandeau --}}
<x-slot:header>
<x-mail::header :url="rtrim(config('app.url'), '/').'/'.$loc">
ELECINFO
</x-mail::header>
</x-slot:header>

{{-- Corps --}}
{!! $slot !!}

{{-- Sous-texte --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Pied de page : identité et coordonnées de l'entreprise (modifiables dans Paramètres) --}}
<x-slot:footer>
<x-mail::footer>
<p class="tagline">{{ $c['name'] ?? 'ELECINFO' }} · {{ $c['tagline'][$loc] ?? $c['tagline']['fr'] ?? '' }}</p>
<p>{{ $c['address'] ?? '' }}, {{ $c['city'] ?? 'Kinshasa' }}, {{ __('RD Congo') }}</p>
<p>@foreach ($c['phones'] ?? [] as $phone)<a href="tel:{{ preg_replace('/[^+\d]/', '', $phone) }}">{{ $phone }}</a>@if (! $loop->last) · @endif @endforeach @if (! empty($c['email'])) · <a href="mailto:{{ $c['email'] }}">{{ $c['email'] }}</a>@endif</p>
<p><a href="{{ rtrim($c['website'] ?? config('app.url'), '/') }}/{{ $loc }}">{{ preg_replace('#^https?://#', '', rtrim($c['website'] ?? config('app.url'), '/')) }}</a></p>
@if (! empty($c['rccm']) || ! empty($c['id_nat']))
<p>@if (! empty($c['rccm']))RCCM {{ $c['rccm'] }}@endif @if (! empty($c['id_nat'])) · {{ __('Id. nat.') }} {{ $c['id_nat'] }}@endif</p>
@endif
<p>© {{ date('Y') }} {{ $c['name'] ?? 'ELECINFO' }}</p>
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
