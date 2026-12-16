@props(['heading', 'sub' => null, 'below' => null])
<section class="bg-mist py-14 sm:py-20">
    <div class="wrap">
        <div class="mx-auto max-w-md">
            <div class="card p-6 shadow-card sm:p-8">
                <h1 class="font-display text-2xl font-bold">{{ $heading }}</h1>
                @if ($sub)<p class="mt-2 text-[15px] text-steel">{{ $sub }}</p>@endif
                <div class="mt-6">{{ $slot }}</div>
            </div>
            @if ($below)<div class="mt-6 text-center text-[15px]">{{ $below }}</div>@endif
        </div>
    </div>
</section>
