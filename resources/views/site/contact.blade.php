@extends('layouts.site', ['title' => __('Contacter ELECINFO à Kinshasa'), 'description' => __('ELECINFO, 41, avenue Baobab, Kalamu, Kinshasa. Appel ou WhatsApp au :phone, ou e-mail, pour un devis, un dépannage ou un conseil technique.', ['phone' => company('phones.0')])])

@section('content')
    @php $c = company(); @endphp
    @include('site.partials.page-hero', ['heading' => __('Nous contacter'), 'intro' => __('Une question, un projet, un suivi de dossier : écrivez-nous ou passez nous voir.'), 'crumbs' => [[__('Contact'), null]]])

    <section class="wrap grid gap-12 py-14 lg:grid-cols-12">
        <div class="space-y-5 lg:col-span-4">
            <div class="card p-6">
                <h2 class="text-lg font-bold">{{ __('Coordonnées') }}</h2>
                <address class="mt-4 space-y-4 text-[15px] not-italic">
                    <p class="flex gap-3"><x-lucide name="map-pin" class="mt-0.5 size-5 shrink-0 text-energy" /><span>{{ $c['address'] }}<br>{{ $c['city'] }}, {{ __('République démocratique du Congo') }}</span></p>
                    @foreach ($c['phones'] as $p)<p class="flex gap-3"><x-lucide name="phone" class="mt-0.5 size-5 shrink-0 text-energy" /><a href="{{ phone_href($p) }}" class="font-semibold no-underline">{{ $p }}</a></p>@endforeach
                    <p class="flex gap-3"><x-lucide name="mail" class="mt-0.5 size-5 shrink-0 text-energy" /><span class="flex flex-col gap-2"><a href="mailto:{{ $c['email'] }}" class="inline-block py-1 font-semibold no-underline">{{ $c['email'] }}</a>@if (! empty($c['email_alt']))<a href="mailto:{{ $c['email_alt'] }}" class="inline-block py-1 no-underline">{{ $c['email_alt'] }}</a>@endif</span></p>
                    <p class="flex gap-3"><x-lucide name="clock" class="mt-0.5 size-5 shrink-0 text-energy" /><span>{{ $c['opening_hours'][app()->getLocale()] }}</span></p>
                </address>
                @php $wa = preg_replace('/\D+/', '', (string) $c['whatsapp']); @endphp
                @if ($wa)<a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="btn mt-6 w-full bg-[#1F7A43] text-white hover:bg-[#17633A]"><x-lucide name="message-circle" class="size-5" /> {{ __('Écrire sur WhatsApp') }}</a>@endif
            </div>
            <div class="grid gap-3">
                <a href="{{ lroute('quote.create') }}" class="btn-primary">{{ __('Demander un devis') }}</a>
                <a href="{{ lroute('intervention.create') }}" class="btn-secondary">{{ __('Signaler une panne') }}</a>
            </div>
        </div>

        <form method="post" action="{{ lroute('contact.store') }}" class="lg:col-span-8" novalidate>
            @csrf
            <h2 class="text-xl font-bold">{{ __('Envoyer un message') }}</h2>
            <div class="mt-6 grid gap-5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="subject" class="field-label">{{ __('Objet') }}</label>
                    <select id="subject" name="subject" class="input">@foreach (\App\Http\Controllers\Site\ContactController::subjects() as $v => $l)<option value="{{ $v }}" @selected(old('subject', $subject) === $v)>{{ $l }}</option>@endforeach</select>
                </div>
                <div>
                    <label for="name" class="field-label">{{ __('Nom et prénom') }} <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="name" name="name" value="{{ old('name', auth()->user()?->name) }}" required autocomplete="name" class="input" @error('name') aria-invalid="true" @enderror>
                    @error('name')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="company" class="field-label">{{ __('Entreprise') }}</label>
                    <input id="company" name="company" value="{{ old('company') }}" autocomplete="organization" class="input">
                </div>
                <div>
                    <label for="email" class="field-label">{{ __('E-mail') }}</label>
                    <input id="email" name="email" type="email" value="{{ old('email', auth()->user()?->email) }}" autocomplete="email" class="input" @error('email') aria-invalid="true" @enderror>
                    @error('email')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="phone" class="field-label">{{ __('Téléphone') }}</label>
                    <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" autocomplete="tel" class="input" @error('phone') aria-invalid="true" @enderror>
                    <p class="field-hint">{{ __('E-mail ou téléphone : au moins l\'un des deux') }}</p>
                    @error('phone')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="message" class="field-label">{{ __('Message') }} <span class="text-danger" aria-hidden="true">*</span></label>
                    <textarea id="message" name="message" rows="6" required class="input" @error('message') aria-invalid="true" @enderror>{{ old('message') }}</textarea>
                    @error('message')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>
            <label class="mt-5 flex items-start gap-3 text-[15px]">
                <input type="checkbox" name="privacy" value="1" required class="mt-1 size-4 accent-deep">
                <span>{!! __('J\'accepte que mes données soient utilisées pour traiter ma demande, conformément à la :link.', ['link' => '<a href="'.lroute('privacy').'" target="_blank">'.e(__('politique de confidentialité')).'</a>']) !!}</span>
            </label>
            @error('privacy')<p class="field-error">{{ $message }}</p>@enderror
            <input type="hidden" name="form_token" value="{{ is_string(old('form_token')) ? old('form_token') : \App\Services\SpamFilter::token() }}">
            <input type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">
            <button type="submit" class="btn-primary mt-6">{{ __('Envoyer') }} <x-lucide name="send" class="size-4" /></button>
        </form>
    </section>
@endsection
