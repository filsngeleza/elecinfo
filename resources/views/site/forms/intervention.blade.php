@extends('layouts.site', ['title' => __('Signaler une panne : dépannage à Kinshasa'), 'description' => __('Panne électrique, solaire, informatique ou électronique à Kinshasa ? Signalez-la en ligne : ELECINFO évalue l\'urgence, vous rappelle et planifie la réparation.')])

@section('content')
    @include('site.partials.page-hero', ['heading' => __('Demande d\'intervention'), 'intro' => __('Panne, dysfonctionnement ou maintenance : décrivez la situation, nous qualifions l\'urgence et revenons vers vous pour planifier le passage d\'un technicien.'), 'crumbs' => [[__('Demande d\'intervention'), null]]])

    <section class="wrap grid gap-12 py-14 lg:grid-cols-12">
        <form method="post" action="{{ lroute('intervention.store') }}" enctype="multipart/form-data" class="lg:col-span-8" novalidate>
            @csrf
            @if ($errors->any())
                <div class="mb-8 rounded-md border border-danger/30 bg-danger/5 p-4 text-[15px] text-danger" role="alert">
                    <p class="font-semibold">{{ __('Certains champs sont à corriger :') }}</p>
                    <ul class="mt-2 list-disc pl-5">@foreach (array_slice($errors->all(), 0, 6) as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif

            <div class="rounded-md border border-signal/40 bg-signal/10 p-4 text-[15px] text-navy">
                <p class="flex gap-2.5"><x-lucide name="circle-alert" class="mt-0.5 size-5 shrink-0 text-[#8A5A00]" /><span><strong>{{ __('Danger immédiat (fumée, étincelles, câble à nu) ?') }}</strong> {{ __('Coupez le disjoncteur général si vous pouvez le faire sans risque, éloignez les personnes et appelez-nous directement.') }} <a href="{{ phone_href(company('phones')[0]) }}" class="font-semibold whitespace-nowrap">{{ company('phones')[0] }}</a></span></p>
            </div>

            <h2 class="mt-10 text-xl font-bold">{{ __('La panne') }}</h2>
            <div class="mt-5 grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="domain" class="field-label">{{ __('Domaine') }} <span class="text-danger" aria-hidden="true">*</span></label>
                    <select id="domain" name="domain" required class="input">
                        <option value="">{{ __('Choisir…') }}</option>
                        @foreach (config('elecinfo.domains') as $k => $d)@continue(in_array($k, ['conseil', 'commerce']))<option value="{{ $k }}" @selected(old('domain', $domain) === $k)>{{ domain_label($k) }}</option>@endforeach
                    </select>
                    @error('domain')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="type" class="field-label">{{ __('Type de demande') }} <span class="text-danger" aria-hidden="true">*</span></label>
                    <select id="type" name="type" required class="input">
                        @foreach (['depannage' => __('Dépannage (panne)'), 'corrective' => __('Réparation d\'un défaut connu'), 'preventive' => __('Maintenance préventive'), 'installation' => __('Installation ou modification')] as $v => $l)<option value="{{ $v }}" @selected(old('type', 'depannage') === $v)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <fieldset class="sm:col-span-2">
                    <legend class="field-label">{{ __('Niveau d\'urgence') }} <span class="text-danger" aria-hidden="true">*</span></legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach (['urgent' => __('Tout est arrêté ou risque pour la sécurité'), 'high' => __('Fonctionnement fortement perturbé'), 'normal' => __('Gêne, mais l\'activité continue'), 'planned' => __('Pas urgent, à planifier')] as $v => $l)
                            <label class="choice"><input type="radio" name="urgency" value="{{ $v }}" required @checked(old('urgency', 'normal') === $v)><span>{{ $l }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="sm:col-span-2">
                    <label for="equipment" class="field-label">{{ __('Équipement concerné') }}</label>
                    <input id="equipment" name="equipment" value="{{ old('equipment') }}" class="input" placeholder="{{ __('Exemple : onduleur 5 kVA, tableau électrique, routeur, caméra…') }}">
                </div>
                <div class="sm:col-span-2">
                    <label for="description" class="field-label">{{ __('Que se passe-t-il ?') }} <span class="text-danger" aria-hidden="true">*</span></label>
                    <textarea id="description" name="description" rows="5" required class="input" placeholder="{{ __('Depuis quand, ce que vous observez (voyants, bruits, messages d\'erreur), ce qui a déjà été tenté…') }}" @error('description') aria-invalid="true" @enderror>{{ old('description') }}</textarea>
                    @error('description')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">@include('site.forms.files', ['label' => __('Photos de l\'équipement ou de l\'écran d\'erreur')])</div>
            </div>

            <h2 class="mt-12 text-xl font-bold">{{ __('Lieu de l\'intervention') }}</h2>
            <div class="mt-5 grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="commune" class="field-label">{{ __('Commune') }} <span class="text-danger" aria-hidden="true">*</span></label>
                    <select id="commune" name="commune" required class="input"><option value="">{{ __('Choisir…') }}</option>@foreach (\App\Support\QuoteForm::COMMUNES as $c)<option @selected(old('commune') === $c)>{{ $c }}</option>@endforeach<option value="Autre" @selected(old('commune') === 'Autre')>{{ __('Autre / hors Kinshasa') }}</option></select>
                    @error('commune')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="site_address" class="field-label">{{ __('Adresse') }} <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="site_address" name="site_address" value="{{ old('site_address') }}" required class="input" placeholder="{{ __('Avenue, numéro, quartier, repère') }}">
                    @error('site_address')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>

            <h2 class="mt-12 text-xl font-bold">{{ __('Vos coordonnées') }}</h2>
            <div class="mt-5">@include('site.forms.contact-fields')</div>
            <button type="submit" class="btn-primary mt-8 w-full sm:w-auto">{{ __('Envoyer la demande d\'intervention') }} <x-lucide name="send" class="size-4" /></button>
        </form>

        <aside class="lg:col-span-4">
            <div class="sticky top-24 space-y-5">
                <div class="card p-6">
                    <h2 class="text-lg font-bold">{{ __('Délais de prise en charge visés') }}</h2>
                    <dl class="mt-4 space-y-3 text-[15px]">
                        @foreach (['urgent' => [__('Urgent'), __('rappel sous 4 h ouvrées')], 'high' => [__('Perturbé'), __('rappel sous 24 h')], 'normal' => [__('Normal'), __('planification sous 3 jours')]] as [$t, $d])
                            <div class="flex justify-between gap-3"><dt class="font-semibold">{{ $t }}</dt><dd class="text-right text-steel">{{ $d }}</dd></div>
                        @endforeach
                    </dl>
                    <p class="mt-4 text-[13px] text-steel">{{ __('Délais indicatifs hors contrat de maintenance. Les contrats fixent des délais garantis.') }}</p>
                </div>
                <div class="card p-6">
                    <h2 class="text-lg font-bold">{{ __('Suivre vos interventions') }}</h2>
                    <p class="mt-2 text-[15px] text-steel">{{ __('Avec un espace client, vous suivez le statut et retrouvez les rapports d\'intervention.') }}</p>
                    <a href="{{ auth()->check() ? lroute('portal.dashboard') : lroute('register') }}" class="btn-secondary mt-4 w-full">{{ __('Mon espace client') }}</a>
                </div>
            </div>
        </aside>
    </section>
@endsection
