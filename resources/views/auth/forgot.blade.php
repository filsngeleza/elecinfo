@extends('layouts.site', ['title' => __('Mot de passe oublié'), 'noindex' => true])
@section('content')
    <x-auth-card :heading="__('Mot de passe oublié')" :sub="__('Indiquez votre adresse e-mail : nous vous envoyons un lien pour choisir un nouveau mot de passe.')">
        <form method="post" action="{{ lroute('password.email') }}" class="space-y-5">@csrf
            <div><label for="email" class="field-label">{{ __('E-mail') }}</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="input">@error('email')<p class="field-error">{{ $message }}</p>@enderror</div>
            <button type="submit" class="btn-primary w-full">{{ __('Envoyer le lien') }}</button>
        </form>
        <x-slot:below><a href="{{ lroute('login') }}">{{ __('Retour à la connexion') }}</a></x-slot:below>
    </x-auth-card>
@endsection
