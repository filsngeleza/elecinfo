@extends('layouts.site', ['title' => __('Merci'), 'noindex' => true])

@section('content')
    <section class="wrap py-20">
        <div class="mx-auto max-w-2xl text-center">
            <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-deep/10 text-deep"><x-lucide name="circle-check" class="size-9" /></span>
            <h1 class="mt-6 h-section">{{ match ($kind) { 'quote' => __('Votre demande de devis est enregistrée'), 'intervention' => __('Votre demande d\'intervention est enregistrée'), 'newsletter' => __('Merci pour votre inscription'), default => __('Votre message est bien arrivé') } }}</h1>
            @if ($reference)
                <p class="mt-6 inline-flex items-center gap-2 rounded-md bg-mist px-4 py-2 text-[15px]">{{ __('Votre référence') }} : <strong class="font-display text-lg font-bold text-deep">{{ $reference }}</strong></p>
            @endif
            <p class="lead mt-6">{{ $kind === 'newsletter' ? __('Confirmez votre adresse avec le lien que nous venons de vous envoyer.') : __('Un membre de l\'équipe vous rappelle sous 24 heures ouvrées. Un accusé de réception vous a été envoyé si vous avez indiqué une adresse e-mail.') }}</p>
            @if (in_array($kind, ['quote', 'intervention'], true) && ! auth()->check())
                <div class="mt-8 card p-6 text-left">
                    <h2 class="text-lg font-bold">{{ __('Suivez vos demandes en ligne') }}</h2>
                    <p class="mt-2 text-[15px] text-steel">{{ __('Créez votre espace client avec la même adresse e-mail pour retrouver vos demandes, devis et interventions.') }}</p>
                    <a href="{{ lroute('register') }}" class="btn-secondary mt-4">{{ __('Créer mon espace client') }}</a>
                </div>
            @endif
            <a href="{{ lroute('home') }}" class="mt-8 inline-flex items-center gap-1.5 font-semibold no-underline"><x-lucide name="arrow-right" class="size-4 rotate-180" /> {{ __('Retour à l\'accueil') }}</a>
        </div>
    </section>
@endsection
