@extends('layouts.site', ['title' => __('Demander un devis à Kinshasa'), 'description' => __('Demandez un devis pour vos travaux à Kinshasa : électricité, solaire, informatique, électronique, domotique ou maintenance. Réponse sous 24 h ouvrées.')])

@section('content')
    @include('site.partials.page-hero', ['heading' => __('Demander un devis'), 'intro' => __('Quelques questions adaptées à votre projet. Un technicien vous rappelle sous 24 heures ouvrées pour organiser la visite.'), 'crumbs' => [[__('Demande de devis'), null]]])

    <section class="wrap grid gap-12 py-14 lg:grid-cols-12">
        <form method="post" action="{{ lroute('quote.store') }}" enctype="multipart/form-data" class="lg:col-span-8" novalidate
              x-data="{ domain: @js(old('domain', $domain)) }">
            @csrf
            @if ($errors->any())
                <div class="mb-8 rounded-md border border-danger/30 bg-danger/5 p-4 text-[15px] text-danger" role="alert" tabindex="-1" x-init="$el.focus()">
                    <p class="font-semibold">{{ __('Certains champs sont à corriger :') }}</p>
                    <ul class="mt-2 list-disc pl-5">@foreach (array_slice($errors->all(), 0, 6) as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif

            <fieldset>
                <legend class="flex items-center gap-3 text-xl font-bold"><span class="flex size-8 items-center justify-center rounded-full bg-deep font-display text-sm text-white">1</span>{{ __('Votre projet concerne') }}</legend>
                <div class="mt-5 grid gap-3 sm:grid-cols-2">
                    @foreach (config('elecinfo.domains') as $key => $d)
                        <label class="choice items-start py-3.5" >
                            <input type="radio" name="domain" value="{{ $key }}" x-model="domain" required class="mt-0.5">
                            <x-lucide :name="$d['icon']" class="size-5 shrink-0 text-energy" />
                            <span class="font-medium">{{ domain_label($key) }}</span>
                        </label>
                    @endforeach
                </div>
                @error('domain')<p class="field-error">{{ $message }}</p>@enderror
            </fieldset>

            <div x-show="domain" x-cloak x-transition.opacity class="mt-12">
                <h2 class="flex items-center gap-3 text-xl font-bold"><span class="flex size-8 items-center justify-center rounded-full bg-deep font-display text-sm text-white">2</span>{{ __('Votre besoin') }}</h2>

                @foreach ($fields as $key => $group)
                    <fieldset x-show="domain === '{{ $key }}'" :disabled="domain !== '{{ $key }}'" class="mt-6 grid gap-5 sm:grid-cols-2">
                        <legend class="sr-only">{{ domain_label($key) }}</legend>
                        @foreach ($group as $f)
                            @include('site.forms.field', ['f' => $f, 'prefix' => $key])
                        @endforeach
                    </fieldset>
                @endforeach

                <div class="mt-6 grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="description" class="field-label">{{ __('Décrivez votre besoin') }} <span class="text-danger" aria-hidden="true">*</span></label>
                        <textarea id="description" name="description" rows="5" required minlength="10" class="input" placeholder="{{ __('Exemple : bureau de 8 postes, coupures fréquentes, nous voulons garder Internet et l\'éclairage pendant les coupures.') }}" @error('description') aria-invalid="true" @enderror>{{ old('description', $product ? __('Produit : :p', ['p' => $product]) : '') }}</textarea>
                        @error('description')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="timeline" class="field-label">{{ __('Délai souhaité') }}</label>
                        <select id="timeline" name="timeline" class="input"><option value="">{{ __('Choisir…') }}</option>@foreach (\App\Support\QuoteForm::timelines() as $v => $l)<option value="{{ $v }}" @selected(old('timeline') === $v)>{{ $l }}</option>@endforeach</select>
                    </div>
                    <div>
                        <label for="budget_range" class="field-label">{{ __('Budget indicatif') }}</label>
                        <select id="budget_range" name="budget_range" class="input"><option value="">{{ __('Choisir…') }}</option>@foreach (\App\Support\QuoteForm::budgets() as $v => $l)<option value="{{ $v }}" @selected(old('budget_range') === $v)>{{ $l }}</option>@endforeach</select>
                    </div>
                    <div class="sm:col-span-2">@include('site.forms.files')</div>
                </div>

                <h2 class="mt-12 flex items-center gap-3 text-xl font-bold"><span class="flex size-8 items-center justify-center rounded-full bg-deep font-display text-sm text-white">3</span>{{ __('Lieu et visite technique') }}</h2>
                <div class="mt-6 grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="commune" class="field-label">{{ __('Commune') }}</label>
                        <select id="commune" name="commune" class="input"><option value="">{{ __('Choisir…') }}</option>@foreach (\App\Support\QuoteForm::COMMUNES as $c)<option @selected(old('commune') === $c)>{{ $c }}</option>@endforeach<option value="Autre" @selected(old('commune') === 'Autre')>{{ __('Autre / hors Kinshasa') }}</option></select>
                    </div>
                    <div>
                        <label for="preferred_visit_date" class="field-label">{{ __('Date de visite souhaitée') }}</label>
                        <input id="preferred_visit_date" name="preferred_visit_date" type="date" min="{{ today()->toDateString() }}" value="{{ old('preferred_visit_date') }}" class="input">
                        <p class="field-hint">{{ __('Nous confirmons le créneau par téléphone') }}</p>
                        @error('preferred_visit_date')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="site_address" class="field-label">{{ __('Adresse du site') }}</label>
                        <input id="site_address" name="site_address" value="{{ old('site_address') }}" autocomplete="street-address" class="input" placeholder="{{ __('Avenue, numéro, quartier, repère') }}">
                    </div>
                </div>

                <h2 class="mt-12 flex items-center gap-3 text-xl font-bold"><span class="flex size-8 items-center justify-center rounded-full bg-deep font-display text-sm text-white">4</span>{{ __('Vos coordonnées') }}</h2>
                <div class="mt-6">@include('site.forms.contact-fields')</div>

                <button type="submit" class="btn-primary mt-8 w-full sm:w-auto">{{ __('Envoyer ma demande') }} <x-lucide name="send" class="size-4" /></button>
            </div>
        </form>

        <aside class="lg:col-span-4">
            <div class="sticky top-24 space-y-5">
                <div class="card p-6">
                    <h2 class="text-lg font-bold">{{ __('Comment ça se passe ?') }}</h2>
                    <ol class="mt-4 space-y-4 text-[15px]">
                        @foreach ([__('Nous vous rappelons sous 24 heures ouvrées.'), __('Un technicien visite le site si nécessaire.'), __('Vous recevez un devis détaillé par e-mail.'), __('Vous l\'acceptez ou le refusez en ligne.')] as $i => $step)
                            <li class="flex gap-3"><span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-deep/10 text-xs font-bold text-deep">{{ $i + 1 }}</span>{{ $step }}</li>
                        @endforeach
                    </ol>
                </div>
                <div class="rounded-lg bg-navy p-6 text-white">
                    <x-lucide name="sun" class="size-7 text-lime" />
                    <h2 class="mt-3 text-lg font-bold text-white">{{ __('Projet solaire ?') }}</h2>
                    <p class="mt-1 text-[15px] text-[#A9B6BC]">{{ __('Estimez d\'abord vos besoins avec le simulateur : le résultat sera joint à votre demande.') }}</p>
                    <a href="{{ lroute('simulator') }}" class="btn-solar mt-4 w-full">{{ __('Ouvrir le simulateur') }}</a>
                </div>
                <div class="card p-6 text-[15px]">
                    <p class="font-semibold">{{ __('Vous préférez appeler ?') }}</p>
                    @foreach (company('phones') as $p)<a href="{{ phone_href($p) }}" class="mt-2 flex items-center gap-2 font-semibold no-underline"><x-lucide name="phone" class="size-4" />{{ $p }}</a>@endforeach
                </div>
            </div>
        </aside>
    </section>
@endsection
