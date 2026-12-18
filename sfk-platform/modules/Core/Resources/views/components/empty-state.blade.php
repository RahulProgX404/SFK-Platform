@props(['title' => null, 'why' => null, 'action' => null, 'href' => null, 'click' => null, 'js' => null, 'compact' => false])
{{--
    The empty state of every screen (user 2026-12-16, the 10 states): why it is empty, then one next step — a link (href)
    or a Livewire call (click) or a script (js, an Alpine x-on:click expression). The dashboard cards and 行先掲示板 show the
    title alone (user 2026-12-18: no long message there). Used as <x-core::empty-state why="…" action="…" href="…" />. Styles: Core states.css
    (.sfk-empty-state), so the 取引先ポータル and the dashboards look alike. compact: inside a card or a related table.
--}}
<div {{ $attributes->class(['sfk-empty-state', 'is-compact' => $compact]) }} role="status">
    @if (filled($title))
        <p class="sfk-empty-state-title">{{ $title }}</p>
    @endif
    @if (filled($why))
        <p class="sfk-empty-state-why">{{ $why }}</p>
    @endif
    @if (filled($action) && filled($href))
        <a class="sfk-empty-state-action" href="{{ $href }}">{{ $action }}</a>
    @elseif (filled($action) && filled($click))
        <button type="button" class="sfk-empty-state-action" wire:click="{{ $click }}">{{ $action }}</button>
    @elseif (filled($action) && filled($js))
        <button type="button" class="sfk-empty-state-action" x-data x-on:click="{{ $js }}">{{ $action }}</button>
    @endif
</div>
