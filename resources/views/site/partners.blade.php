@extends('layouts.site', ['title' => __('Partenaires et fournisseurs d\'ELECINFO'), 'description' => __('Les partenaires, fournisseurs et marques de matériel électrique, solaire et informatique avec lesquels ELECINFO travaille à Kinshasa et en RDC.')])

@section('content')
    @include('site.partials.page-hero', ['heading' => __('Nos partenaires'), 'intro' => __('Fabricants, distributeurs et partenaires techniques avec lesquels nous travaillons. Chaque logo est affiché avec l\'autorisation de son propriétaire.'), 'crumbs' => [[__('Partenaires'), null]]])
    <section class="wrap py-14">
        @if ($partners->isEmpty())
            @include('site.partials.empty', ['icon' => 'handshake', 'title' => __('Liste en cours de constitution'), 'text' => __('Nous publierons ici nos partenaires dès réception de leur autorisation d\'affichage. Vous êtes fabricant ou distributeur ?'), 'action' => '<a class="btn-secondary" href="'.lroute('contact').'">'.e(__('Devenir partenaire')).'</a>'])
        @else
            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($partners as $p)
                    <div class="card flex flex-col p-6">
                        <div class="flex h-16 items-center">@if ($p->logo)<img src="{{ $p->logo->url(320) }}" alt="{{ $p->name }}" class="max-h-14 w-auto" loading="lazy">@else<span class="font-display text-xl font-bold">{{ $p->name }}</span>@endif</div>
                        <h2 class="mt-4 text-lg font-bold">{{ $p->name }}</h2>
                        @if ($p->tr('description'))<p class="mt-2 flex-1 text-[15px] text-steel">{{ $p->tr('description') }}</p>@endif
                        @if ($p->url)<a href="{{ $p->url }}" target="_blank" rel="noopener" class="mt-4 inline-flex items-center gap-1 text-sm font-semibold no-underline">{{ __('Site web') }} <x-lucide name="arrow-up-right" class="size-4" /></a>@endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>
@endsection
