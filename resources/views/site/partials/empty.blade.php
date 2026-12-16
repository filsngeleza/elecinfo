<div class="rounded-lg border border-dashed border-line bg-mist/60 px-6 py-14 text-center">
    <span class="mx-auto flex size-14 items-center justify-center rounded-full bg-white text-energy"><x-lucide :name="$icon ?? 'info'" class="size-7" /></span>
    <h2 class="mt-5 text-xl font-bold">{{ $title }}</h2>
    @isset($text)<p class="mx-auto mt-2 max-w-xl text-[15px] text-steel">{{ $text }}</p>@endisset
    @isset($action)<div class="mt-6">{!! $action !!}</div>@endisset
</div>
