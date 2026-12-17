@extends('layouts.site', ['title' => __('Emplois chez ELECINFO à Kinshasa'), 'description' => __('Rejoindre ELECINFO à Kinshasa : offres d\'emploi pour techniciens, ingénieurs et commerciaux en électricité, énergie solaire, informatique et électronique.')])

@section('content')
    @include('site.partials.page-hero', ['heading' => __('Rejoindre ELECINFO'), 'intro' => __('Techniciens, ingénieurs, commerciaux : nous recherchons des personnes fières d\'un travail propre et sûr.'), 'crumbs' => [[__('Carrières'), null]]])
    <section class="wrap py-14">
        @if ($offers->isEmpty())
            @include('site.partials.empty', ['icon' => 'briefcase', 'title' => __('Aucune offre ouverte pour le moment'), 'text' => __('Vous pouvez nous adresser une candidature spontanée (CV et lettre) via le formulaire de contact.'), 'action' => '<a class="btn-primary" href="'.lroute('contact', ['sujet' => 'candidature']).'">'.e(__('Candidature spontanée')).'</a>'])
        @else
            <div class="divide-y divide-line border-y border-line">
                @foreach ($offers as $o)
                    <a href="{{ lroute('careers.show', $o->slugFor()) }}" class="flex flex-col gap-2 py-6 no-underline sm:flex-row sm:items-center sm:justify-between">
                        <span><span class="block text-lg font-bold text-navy">{{ $o->tr('title') }}</span><span class="text-sm text-steel">{{ $o->location }}@if ($o->contract_type) · {{ $o->contract_type }}@endif @if ($o->closes_on) · {{ __('Date limite : :d', ['d' => $o->closes_on->format('d/m/Y')]) }}@endif</span></span>
                        <span class="inline-flex items-center gap-1 font-semibold text-deep">{{ __('Voir l\'offre') }} <x-lucide name="arrow-right" class="size-4" /></span>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
@endsection
