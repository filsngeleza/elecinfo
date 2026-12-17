<a href="{{ lroute(($cs->kind === 'projet' ? 'projects' : 'realisations').'.show', $cs->slugFor()) }}" class="card card-hover group flex flex-col overflow-hidden no-underline">
    <div class="aspect-[16/10] bg-mist">
        @if ($cs->image)
            <img src="{{ $cs->image->url(640) }}" srcset="{{ $cs->image->srcset() }}" sizes="(min-width: 768px) 33vw, 100vw" alt="{{ $cs->image->tr('alt') }}" class="size-full object-cover" loading="lazy">
        @else
            <div class="flex size-full items-center justify-center text-energy/40"><x-lucide :name="config('elecinfo.domains.'.$cs->domain.'.icon', 'zap')" class="size-14" /></div>
        @endif
    </div>
    <div class="flex flex-1 flex-col p-5">
        @if ($cs->is_demo)<x-demo-badge class="mb-2" />@endif
        <p class="text-[13px] font-semibold text-energy">{{ domain_label($cs->domain, true) }}@if ($cs->location) · {{ $cs->location }}@endif</p>
        <h3 class="mt-2 text-lg font-bold">{{ $cs->tr('title') }}</h3>
        <p class="mt-2 line-clamp-3 text-[15px] text-steel">{{ $cs->tr('summary') }}</p>
    </div>
</a>
