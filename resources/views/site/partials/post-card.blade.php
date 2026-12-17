<a href="{{ lroute('blog.show', $post->slugFor()) }}" class="card card-hover group flex flex-col overflow-hidden no-underline">
    <div class="aspect-[16/9] bg-mist">
        @if ($post->image)
            <img src="{{ $post->image->url(640) }}" alt="{{ $post->image->tr('alt') }}" class="size-full object-cover" loading="lazy">
        @else
            <div class="flex size-full items-center justify-center text-energy/40"><x-lucide name="newspaper" class="size-12" /></div>
        @endif
    </div>
    <div class="flex flex-1 flex-col p-5">
        @if ($post->is_demo)<x-demo-badge class="mb-2" />@endif
        <p class="text-[13px] text-steel"><time datetime="{{ ($post->publish_at ?? $post->created_at)->toDateString() }}">{{ ($post->publish_at ?? $post->created_at)->translatedFormat('j F Y') }}</time>@if ($post->category) · {{ $post->category->tr('name') }}@endif</p>
        <h3 class="mt-2 text-lg font-bold">{{ $post->tr('title') }}</h3>
        <p class="mt-2 line-clamp-3 text-[15px] text-steel">{{ $post->tr('excerpt') }}</p>
    </div>
</a>
