@extends('layouts.site', ['title' => $post->tr('seo_title') ?: $post->tr('title'), 'description' => $post->tr('seo_description') ?: $post->tr('excerpt'), 'ogType' => 'article', 'ogImage' => $post->image?->url(1200), 'noindex' => (bool) $post->is_demo])

@section('content')
    @include('site.partials.page-hero', ['heading' => $post->tr('title'), 'intro' => $post->tr('excerpt'), 'crumbs' => [[__('Actualités'), lroute('blog.index')], [$post->tr('title'), null]]])
    <article class="wrap py-14">
        <div class="mx-auto max-w-3xl">
            @if ($post->is_demo)<x-demo-badge long class="mb-6" />@endif
            <p class="text-sm text-steel"><time datetime="{{ ($post->publish_at ?? $post->created_at)->toIso8601String() }}">{{ ($post->publish_at ?? $post->created_at)->translatedFormat('j F Y') }}</time>@if ($post->author) · {{ $post->author->name }}@endif @if ($post->category) · {{ $post->category->tr('name') }}@endif</p>
            @if ($post->image)<img src="{{ $post->image->url(1280) }}" srcset="{{ $post->image->srcset() }}" sizes="(min-width: 768px) 768px, 100vw" alt="{{ $post->image->tr('alt') }}" class="mt-6 w-full rounded-lg">@endif
            <div class="prose-ei mt-8">{!! \App\Support\Html::clean($post->tr('body')) !!}</div>
            @php $share = urlencode(url()->current()); @endphp
            <div class="mt-10 flex flex-wrap items-center gap-3 border-t border-line pt-6 text-sm">
                <span class="font-semibold">{{ __('Partager') }} :</span>
                <a href="https://wa.me/?text={{ $share }}" target="_blank" rel="noopener" class="no-underline">WhatsApp</a>
                <a href="https://www.facebook.com/sharer/sharer.php?u={{ $share }}" target="_blank" rel="noopener" class="no-underline">Facebook</a>
                <a href="https://www.linkedin.com/sharing/share-offsite/?url={{ $share }}" target="_blank" rel="noopener" class="no-underline">LinkedIn</a>
            </div>
        </div>
    </article>
    @if ($related->isNotEmpty())
        <section class="bg-mist py-14"><div class="wrap"><h2 class="text-2xl font-bold">{{ __('À lire aussi') }}</h2><div class="mt-8 grid gap-6 md:grid-cols-3">@foreach ($related as $p) @include('site.partials.post-card', ['post' => $p]) @endforeach</div></div></section>
    @endif
    @php $ld = ['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $post->tr('title'), 'datePublished' => ($post->publish_at ?? $post->created_at)->toIso8601String(), 'dateModified' => $post->updated_at->toIso8601String(), 'publisher' => ['@id' => url('/').'#organisation'], 'mainEntityOfPage' => url()->current()]; @endphp
    @push('head')<script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>@endpush
@endsection
