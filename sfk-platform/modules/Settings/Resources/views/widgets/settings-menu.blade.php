{{-- 設定メニュー (Modules\Settings\Filament\Widgets\SettingsMenuWidget): a dashboard card with a tile per settings area. --}}
<div class="sfk-dash-cell sfk-dash-span-12">
    <section class="sfk-dash-card" aria-labelledby="sfk-common-menu-title">
        <header class="sfk-dash-card-head">
            <h2 class="sfk-dash-card-title" id="sfk-common-menu-title">設定メニュー</h2>
        </header>
        <nav class="sfk-common-menu" aria-labelledby="sfk-common-menu-title">
            @foreach ($sections as $section)
                <a href="{{ $section['url'] }}" class="sfk-common-tile">
                    <span class="sfk-common-tile-icon" aria-hidden="true">
                        <x-filament::icon :icon="$section['icon']" />
                    </span>
                    <span class="sfk-common-tile-text">
                        <span class="sfk-common-tile-title">{{ $section['title'] }}</span>
                        <span class="sfk-common-tile-metric">{{ $section['metric'] }}</span>
                    </span>
                    <x-filament::icon icon="heroicon-m-chevron-right" class="sfk-common-tile-chevron" />
                </a>
            @endforeach
        </nav>
    </section>
</div>
