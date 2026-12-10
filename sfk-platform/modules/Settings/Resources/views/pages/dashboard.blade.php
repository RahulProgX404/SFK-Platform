{{--
    Home of 共通管理 (Modules\Settings\Filament\Pages\SettingsDashboard), in the frame of the 白石封筒 dashboard
    (core::filament.portal): the widgets in the dashboard grid, each drawing its own `sfk-dash-cell`.
--}}
<x-filament-panels::page>
    <div class="sfk-dash">
        @foreach ($this->dashboardWidgets() as $widget)
            @livewire($widget, key($widget))
        @endforeach
    </div>
</x-filament-panels::page>
