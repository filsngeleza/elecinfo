@extends('layouts.site', ['title' => __('Nouveau mot de passe'), 'noindex' => true])
@section('content')
    <x-auth-card :heading="__('Choisir un nouveau mot de passe')">
        <form method="post" action="{{ lroute('password.update') }}" class="space-y-5">@csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div><label for="email" class="field-label">{{ __('E-mail') }}</label><input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="username" class="input">@error('email')<p class="field-error">{{ $message }}</p>@enderror</div>
            <div><label for="password" class="field-label">{{ __('Nouveau mot de passe') }}</label><input id="password" name="password" type="password" required autocomplete="new-password" class="input">@error('password')<p class="field-error">{{ $message }}</p>@enderror</div>
            <div><label for="password_confirmation" class="field-label">{{ __('Confirmer le mot de passe') }}</label><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input"></div>
            <button type="submit" class="btn-primary w-full">{{ __('Enregistrer') }}</button>
        </form>
    </x-auth-card>
@endsection
