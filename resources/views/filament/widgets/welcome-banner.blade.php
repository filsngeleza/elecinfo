<x-filament-widgets::widget class="ei-welcome">
    <div class="ei-welcome-card">
        <div class="ei-welcome-pattern" aria-hidden="true"></div>
        <div class="ei-welcome-body">
            <div>
                <p class="ei-welcome-date">{{ $date }}</p>
                <h2 class="ei-welcome-title">{{ $greeting }}, {{ $name }}</h2>
                <p class="ei-welcome-sub">
                    Voici la situation d'ELECINFO aujourd'hui.
                    @if ($role)<span class="ei-welcome-role">{{ $role }}</span>@endif
                </p>
            </div>
            <div class="ei-welcome-actions">
                @foreach ($actions as $a)
                    <a href="{{ $a['url'] }}" class="ei-welcome-btn">
                        <x-filament::icon :icon="$a['icon']" class="ei-welcome-btn-icon" />
                        <span>{{ $a['label'] }}</span>
                    </a>
                @endforeach
                <a href="{{ $siteUrl }}" target="_blank" rel="noopener" class="ei-welcome-btn ei-welcome-btn-ghost">
                    <x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="ei-welcome-btn-icon" />
                    <span>Voir le site</span>
                </a>
            </div>
        </div>
    </div>
</x-filament-widgets::widget>
