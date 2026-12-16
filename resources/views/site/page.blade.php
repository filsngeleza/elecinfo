@extends('layouts.site', ['title' => $page->tr('seo_title') ?: $page->tr('title'), 'description' => $page->tr('seo_description') ?: $page->tr('intro')])

@section('content')
    @include('site.partials.page-hero', ['heading' => $page->tr('title'), 'intro' => $page->tr('intro'), 'crumbs' => [[$page->tr('title'), null]]])
    <div class="wrap py-14 sm:py-20">
        @include('site.partials.blocks', ['blocks' => $page->trRaw('blocks')])
        @if ($page->key === 'contracts')
            <div class="mt-12 flex flex-wrap gap-3">
                <a href="{{ lroute('quote.create', ['domaine' => 'maintenance']) }}" class="btn-primary">{{ __('Demander un contrat de maintenance') }}</a>
                <a href="{{ lroute('intervention.create') }}" class="btn-secondary">{{ __('Signaler une panne') }}</a>
            </div>
        @endif
        <p class="mt-12 text-[13px] text-steel">{{ __('Dernière mise à jour : :date', ['date' => $page->updated_at->translatedFormat('j F Y')]) }}</p>
    </div>
    @unless (in_array($page->key, ['legal', 'privacy', 'terms', 'cookies']))
        @include('site.partials.cta-band')
    @endunless
@endsection
