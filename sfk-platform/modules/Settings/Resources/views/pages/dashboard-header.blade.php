{{--
    Header of the 共通管理 home (SettingsDashboard), the same as the 白石封筒 dashboard's (core::filament.portal-header):
    ダッシュボード, and at its right end a button to the 白石封筒 dashboard ($erp: label, url — null when the user may not
    open it), in the look of that header's 新規作成.
--}}
<header class="sfk-dash-header">
    <h1 class="sfk-dash-heading">ダッシュボード</h1>

    @if ($erp !== null)
        <div class="sfk-dash-header-tools">
            <a href="{{ $erp['url'] }}" class="sfk-dash-create">
                <x-filament::icon icon="heroicon-o-building-office-2" class="sfk-dash-create-icon" />
                <span>{{ $erp['label'] }}</span>
            </a>
        </div>
    @endif
</header>
