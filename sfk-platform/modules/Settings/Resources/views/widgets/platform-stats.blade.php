{{-- Key figures of the platform (Modules\Settings\Filament\Widgets\PlatformStatsWidget): one dashboard card each. --}}
<div class="sfk-dash-cell sfk-dash-span-12">
    <dl class="sfk-common-stats">
        @foreach ($stats as $stat)
            <div @class(['sfk-dash-card', 'sfk-common-stat', 'is-'.$stat['tone']])>
                <dt class="sfk-common-stat-label">
                    <span class="sfk-common-stat-icon" aria-hidden="true"><x-filament::icon :icon="$stat['icon']" /></span>
                    {{ $stat['label'] }}
                </dt>
                <dd class="sfk-common-stat-value">{{ $stat['value'] }}<span class="sfk-common-stat-unit">{{ $stat['unit'] }}</span></dd>
            </div>
        @endforeach
    </dl>
</div>
