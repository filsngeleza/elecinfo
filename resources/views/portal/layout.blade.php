@extends('layouts.site', ['title' => $title ?? __('Espace client'), 'noindex' => true])
@section('content')
    <div class="border-b border-line bg-mist">
        <div class="wrap flex flex-col gap-4 py-6 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-sm text-steel">{{ __('Espace client') }}</p>
                <p class="font-display text-xl font-bold">{{ auth()->user()->client?->name ?? auth()->user()->name }}</p>
            </div>
            <nav class="flex flex-wrap items-center gap-2 text-[15px]" aria-label="{{ __('Espace client') }}">
                <a href="{{ lroute('portal.dashboard') }}" class="btn-sm btn {{ request()->routeIs('*.portal.dashboard') ? 'bg-deep text-white' : 'text-navy hover:bg-white' }}">{{ __('Tableau de bord') }}</a>
                <a href="{{ lroute('portal.orders.index') }}" class="btn-sm btn {{ request()->routeIs('*.portal.orders.*') ? 'bg-deep text-white' : 'text-navy hover:bg-white' }}">{{ __('Mes commandes') }}</a>
                <a href="{{ lroute('portal.profile') }}" class="btn-sm btn {{ request()->routeIs('*.portal.profile') ? 'bg-deep text-white' : 'text-navy hover:bg-white' }}">{{ __('Mon profil') }}</a>
                <form method="post" action="{{ lroute('logout') }}">@csrf<button class="btn-sm btn text-steel hover:bg-white" type="submit"><x-lucide name="log-out" class="size-4" /> {{ __('Déconnexion') }}</button></form>
            </nav>
        </div>
    </div>
    <div class="wrap py-10">@yield('portal')</div>
@endsection
