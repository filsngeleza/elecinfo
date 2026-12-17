@extends('layouts.site', ['title' => __('Questions fréquentes : devis, solaire, dépannage'), 'description' => __('Devis, visite technique, simulateur solaire, dépannage, contrats de maintenance : les réponses d\'ELECINFO aux questions fréquentes de ses clients à Kinshasa.')])

@section('content')
    @include('site.partials.page-hero', ['heading' => __('Questions fréquentes'), 'crumbs' => [[__('FAQ'), null]]])
    @php
        $topics = ['general' => __('Généralités'), 'devis' => __('Devis et visites'), 'solaire' => __('Énergie solaire'), 'intervention' => __('Interventions et maintenance')];
        $ld = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => []];
    @endphp
    <section class="wrap grid gap-12 py-14 lg:grid-cols-12">
        <div class="lg:col-span-8">
            @foreach ($faqs as $topic => $items)
                <h2 class="mt-10 text-xl font-bold first:mt-0">{{ $topics[$topic] ?? ucfirst($topic) }}</h2>
                <div class="mt-4 divide-y divide-line border-y border-line">
                    @foreach ($items as $f)
                        @php $ld['mainEntity'][] = ['@type' => 'Question', 'name' => $f->tr('question'), 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f->tr('answer')]]; @endphp
                        <div x-data="{ open: false }">
                            <h3><button type="button" class="flex w-full items-center justify-between gap-4 py-5 text-left text-[17px] font-semibold" @click="open = !open" :aria-expanded="open" aria-controls="faq-{{ $f->id }}">{{ $f->tr('question') }}<x-lucide name="chevron-down" class="size-5 shrink-0 text-energy transition" ::class="open && 'rotate-180'" /></button></h3>
                            <div id="faq-{{ $f->id }}" x-show="open" x-collapse x-cloak><p class="pb-5 text-[15px] leading-relaxed text-steel">{{ $f->tr('answer') }}</p></div>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
        <aside class="lg:col-span-4">
            <div class="card p-6">
                <x-lucide name="circle-help" class="size-8 text-energy" />
                <h2 class="mt-4 text-lg font-bold">{{ __('Vous ne trouvez pas votre réponse ?') }}</h2>
                <p class="mt-2 text-[15px] text-steel">{{ __('Écrivez-nous ou appelez-nous, nous vous répondons rapidement.') }}</p>
                <a href="{{ lroute('contact') }}" class="btn-primary mt-5 w-full">{{ __('Nous contacter') }}</a>
            </div>
        </aside>
    </section>
    @push('head')<script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>@endpush
@endsection
