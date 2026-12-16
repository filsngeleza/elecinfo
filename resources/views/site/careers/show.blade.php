@extends('layouts.site', ['title' => $offer->tr('title')])

@section('content')
    @include('site.partials.page-hero', ['heading' => $offer->tr('title'), 'intro' => $offer->location.($offer->contract_type ? ' · '.$offer->contract_type : ''), 'crumbs' => [[__('Carrières'), lroute('careers.index')], [$offer->tr('title'), null]]])
    <article class="wrap py-14"><div class="prose-ei mx-auto max-w-3xl">{!! \App\Support\Html::clean($offer->tr('body')) !!}</div>
        <div class="mx-auto mt-10 max-w-3xl"><a href="{{ lroute('contact', ['sujet' => 'candidature']) }}" class="btn-primary">{{ __('Postuler') }}</a></div>
    </article>
@endsection
