{{--
    メッセージ in the top bar of the dashboard's home, right after アプリ (MessagingPlugin, GLOBAL_SEARCH_BEFORE): opens the
    messenger. The same Filament icon button as the bell next to it (gray, large icon, its badge) — same size, color and
    hover (user 2026-11-17). messaging::badge-script writes the unread count into the badge and shows it
    (sfk-has-unread), live with the pushes. A user who also answers messages of other sources (Core MessageSources, e.g.
    the 取引先's chats for administrators — user 2026-12-10) gets a menu of 社内メッセージ and each source with its count,
    and the badge counts them all; the script asks the counts again when a source's pulse moves.
    $url (the messenger, null without it), $sources (list<MessageSource>), $counts (key => count)
--}}
@php
    use Filament\Support\Icons\Heroicon;
    $others = array_sum($counts);
    $pulses = array_values(array_filter(array_map(fn ($source) => $source->pulse, $sources)));
@endphp
<style>
    .fi-topbar-messages-btn:not(.sfk-has-unread) .fi-icon-btn-badge-ctn {
        display: none;
    }

    .sfk-messages-menu .fi-dropdown-list-item-label {
        display: flex;
        align-items: center;
        gap: var(--sfk-space-2);
    }
</style>
@if ($sources === [])
    <x-filament::icon-button
        tag="a"
        :href="$url"
        color="gray"
        :icon="Heroicon::OutlinedChatBubbleLeftRight"
        icon-size="lg"
        label="メッセージ"
        badge="0"
        class="fi-topbar-messages-btn"
        data-sfk-messages-link
    />
@else
    <x-filament::dropdown placement="bottom-end" width="xs" :teleport="true" class="sfk-messages-menu">
        <x-slot name="trigger">
            <x-filament::icon-button
                color="gray"
                :icon="Heroicon::OutlinedChatBubbleLeftRight"
                icon-size="lg"
                label="メッセージ"
                :badge="(string) $others"
                @class(['fi-topbar-messages-btn', 'sfk-has-unread' => $others > 0])
                data-sfk-messages-trigger
                data-counts-url="{{ route('core.message-sources') }}"
                data-pulses="{{ implode(',', $pulses) }}"
            />
        </x-slot>

        <x-filament::dropdown.list>
            @if ($url !== null)
                <x-filament::dropdown.list.item tag="a" :href="$url" :icon="Heroicon::OutlinedChatBubbleLeftRight" data-sfk-messages-link>
                    社内メッセージ
                </x-filament::dropdown.list.item>
            @endif
            @foreach ($sources as $source)
                <x-filament::dropdown.list.item tag="a" :href="($source->url)()" :icon="$source->icon">
                    {{ $source->label }}
                    <span class="sfk-msg-badge" data-sfk-message-source="{{ $source->key }}" data-count="{{ $counts[$source->key] ?? 0 }}" @if (($counts[$source->key] ?? 0) === 0) hidden @endif>{{ ($counts[$source->key] ?? 0) > 99 ? '99+' : ($counts[$source->key] ?? 0) }}</span>
                </x-filament::dropdown.list.item>
            @endforeach
        </x-filament::dropdown.list>
    </x-filament::dropdown>
@endif
