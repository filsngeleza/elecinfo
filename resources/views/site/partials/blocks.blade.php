{{-- Rendu des blocs de l'éditeur de pages (Filament Builder). Le HTML riche est assaini à l'enregistrement. --}}
@foreach ($blocks ?? [] as $block)
    @php $d = $block['data'] ?? []; @endphp
    @switch($block['type'] ?? null)
        @case('rich_text')
            <div class="prose-ei max-w-3xl">{!! \App\Support\Html::clean($d['content'] ?? '') !!}</div>
            @break
        @case('cards')
            <div class="mt-12">
                @if (! empty($d['title']))<h2 class="text-2xl font-bold">{{ $d['title'] }}</h2>@endif
                <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-{{ min(3, max(2, count($d['items'] ?? []))) }}">
                    @foreach ($d['items'] ?? [] as $item)
                        <div class="card p-6">
                            @if (! empty($item['icon']))<span class="flex size-11 items-center justify-center rounded-md bg-deep/8 text-energy"><x-lucide :name="$item['icon']" class="size-5" /></span>@endif
                            <h3 class="mt-4 text-lg font-bold">{{ $item['title'] ?? '' }}</h3>
                            <p class="mt-2 text-[15px] leading-relaxed text-steel">{{ $item['text'] ?? '' }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
            @break
        @case('image')
            @php $m = isset($d['media_id']) ? \App\Models\Media::find($d['media_id']) : null; @endphp
            @if ($m)
                <figure class="my-10">
                    <img src="{{ $m->url(1280) }}" srcset="{{ $m->srcset() }}" sizes="(min-width: 1240px) 1240px, 100vw" alt="{{ $m->tr('alt') }}" class="w-full rounded-lg" loading="lazy">
                    @if (! empty($d['caption']))<figcaption class="mt-2 text-sm text-steel">{{ $d['caption'] }}</figcaption>@endif
                </figure>
            @endif
            @break
        @case('cta')
            <div class="my-12 flex flex-col gap-5 rounded-lg bg-mist p-8 sm:flex-row sm:items-center sm:justify-between">
                <div><h2 class="text-xl font-bold">{{ $d['title'] ?? '' }}</h2>@if (! empty($d['text']))<p class="mt-1 text-steel">{{ $d['text'] }}</p>@endif</div>
                @if (! empty($d['route']) && Route::has(app()->getLocale().'.'.$d['route']))
                    <a href="{{ lroute($d['route']) }}" class="btn-primary shrink-0">{{ $d['label'] ?? __('En savoir plus') }}</a>
                @endif
            </div>
            @break
    @endswitch
@endforeach
