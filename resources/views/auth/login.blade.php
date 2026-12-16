@extends('layouts.site', ['title' => __('Connexion'), 'noindex' => true])
@section('content')
    <x-auth-card :heading="__('Espace client')" :sub="__('Suivez vos demandes, devis et interventions.')">
        <form method="post" action="{{ lroute('login.attempt') }}" class="space-y-5">
            @csrf
            <div><label for="email" class="field-label">{{ __('E-mail') }}</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="input" @error('email') aria-invalid="true" @enderror>@error('email')<p class="field-error">{{ $message }}</p>@enderror</div>
            <div><div class="flex items-center justify-between"><label for="password" class="field-label">{{ __('Mot de passe') }}</label><a href="{{ lroute('password.request') }}" class="mb-1.5 text-sm">{{ __('Mot de passe oublié ?') }}</a></div><input id="password" name="password" type="password" required autocomplete="current-password" class="input"></div>
            <label class="flex items-center gap-2 text-[15px]"><input type="checkbox" name="remember" value="1" class="size-4 accent-deep">{{ __('Rester connecté sur cet appareil') }}</label>
            <button type="submit" class="btn-primary w-full">{{ __('Se connecter') }}</button>
        </form>
        <x-slot:below>{{ __('Pas encore de compte ?') }} <a href="{{ lroute('register') }}" class="font-semibold">{{ __('Créer mon espace client') }}</a></x-slot:below>
    </x-auth-card>
@endsection
