@extends('layouts.site', ['title' => __('Créer un compte'), 'noindex' => true])
@section('content')
    <x-auth-card :heading="__('Créer mon espace client')" :sub="__('Utilisez l\'adresse e-mail de vos demandes précédentes : elles seront automatiquement rattachées après vérification.')">
        <form method="post" action="{{ lroute('register.store') }}" class="space-y-5">
            @csrf
            <div><label for="name" class="field-label">{{ __('Nom et prénom') }}</label><input id="name" name="name" value="{{ old('name') }}" required autocomplete="name" class="input">@error('name')<p class="field-error">{{ $message }}</p>@enderror</div>
            <div><label for="company" class="field-label">{{ __('Entreprise (facultatif)') }}</label><input id="company" name="company" value="{{ old('company') }}" autocomplete="organization" class="input"></div>
            <div><label for="email" class="field-label">{{ __('E-mail') }}</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="input">@error('email')<p class="field-error">{{ $message }}</p>@enderror</div>
            <div><label for="phone" class="field-label">{{ __('Téléphone') }}</label><input id="phone" name="phone" type="tel" value="{{ old('phone') }}" required autocomplete="tel" class="input" placeholder="+243 8XX XXX XXX">@error('phone')<p class="field-error">{{ $message }}</p>@enderror</div>
            <div><label for="password" class="field-label">{{ __('Mot de passe') }}</label><input id="password" name="password" type="password" required autocomplete="new-password" minlength="10" class="input"><p class="field-hint">{{ __('10 caractères minimum, avec des lettres et des chiffres.') }}</p>@error('password')<p class="field-error">{{ $message }}</p>@enderror</div>
            <div><label for="password_confirmation" class="field-label">{{ __('Confirmer le mot de passe') }}</label><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input"></div>
            <label class="flex items-start gap-3 text-[15px]"><input type="checkbox" name="privacy" value="1" required class="mt-1 size-4 accent-deep"><span>{!! __('J\'accepte que mes données soient utilisées pour traiter ma demande, conformément à la :link.', ['link' => '<a href="'.lroute('privacy').'" target="_blank">'.e(__('politique de confidentialité')).'</a>']) !!}</span></label>
            @error('privacy')<p class="field-error">{{ $message }}</p>@enderror
            <button type="submit" class="btn-primary w-full">{{ __('Créer mon compte') }}</button>
        </form>
        <x-slot:below>{{ __('Déjà un compte ?') }} <a href="{{ lroute('login') }}" class="font-semibold">{{ __('Se connecter') }}</a></x-slot:below>
    </x-auth-card>
@endsection
