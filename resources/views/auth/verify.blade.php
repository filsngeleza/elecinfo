@extends('layouts.site', ['title' => __('Vérifiez votre adresse e-mail'), 'noindex' => true])
@section('content')
    <x-auth-card :heading="__('Vérifiez votre adresse e-mail')" :sub="__('Nous venons d\'envoyer un lien de confirmation à :email. Cliquez dessus pour activer votre espace client.', ['email' => auth()->user()->email])">
        <form method="post" action="{{ lroute('verification.send') }}">@csrf<button type="submit" class="btn-secondary w-full">{{ __('Renvoyer le lien') }}</button></form>
        <form method="post" action="{{ lroute('logout') }}" class="mt-3">@csrf<button type="submit" class="w-full py-2 text-sm text-steel underline">{{ __('Se déconnecter') }}</button></form>
    </x-auth-card>
@endsection
