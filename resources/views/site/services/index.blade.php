@extends('layouts.site', ['title' => __('Électricité, solaire et informatique à Kinshasa'), 'description' => __('Électricité BT/HT, panneaux solaires, réseaux informatiques, électronique, domotique, dépannage et conseil technique à Kinshasa, avec un seul interlocuteur.')])

@section('content')
    @include('site.partials.page-hero', ['heading' => __('Nos services'), 'eyebrow' => company('descriptor.'.app()->getLocale()), 'intro' => __('Sept métiers complémentaires pour que votre énergie et vos technologies fonctionnent ensemble, avec un seul interlocuteur responsable.'), 'crumbs' => [[__('Services'), null]]])
    <section class="wrap py-14 sm:py-20">
        <div class="grid gap-6 md:grid-cols-2">
            @foreach ($services as $s)
                <a href="{{ lroute('services.show', $s->slugFor()) }}" class="card card-hover group flex gap-5 p-6 no-underline sm:p-8">
                    <span class="flex size-14 shrink-0 items-center justify-center rounded-lg bg-deep/8 text-energy transition group-hover:bg-deep group-hover:text-white"><x-lucide :name="$s->icon ?: 'zap'" class="size-7" /></span>
                    <span>
                        <span class="block font-display text-xl font-bold text-navy">{{ $s->tr('title') }}</span>
                        <span class="mt-2 block text-[15px] leading-relaxed text-steel">{{ $s->tr('summary') }}</span>
                        <span class="mt-4 inline-flex items-center gap-1.5 text-[15px] font-semibold text-deep">{{ __('Voir le service') }} <x-lucide name="arrow-right" class="size-4" /></span>
                    </span>
                </a>
            @endforeach
        </div>
    </section>
    @include('site.partials.cta-band')
@endsection
