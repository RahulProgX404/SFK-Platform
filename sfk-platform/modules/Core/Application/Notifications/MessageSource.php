<?php

declare(strict_types=1);

namespace Modules\Core\Application\Notifications;

use App\Models\User;
use Closure;
use Filament\Support\Icons\Heroicon;

/**
 * Messages from people outside 社内メッセージ that a user answers (e.g. the 取引先ポータル's chats; user 2026-12-10): listed
 * under the メッセージ icon of the dashboard's top bar with their count. Registered by the module that keeps them
 * (MessageSources::register()).
 */
final readonly class MessageSource
{
    /**
     * @param  string  $key  stable id, e.g. 'partners'
     * @param  string  $label  name in the menu, e.g. 取引先メッセージ
     * @param  Closure(User): bool  $visibleTo  who answers them
     * @param  Closure(): string  $url  where they are read
     * @param  Closure(User): int  $count  what waits for the user — from the cache, never a query on every page
     * @param  string|null  $pulse  the channel of Core's pulse (PulseChannels) that changes when the count may have
     */
    public function __construct(
        public string $key,
        public string $label,
        public Heroicon $icon,
        public Closure $visibleTo,
        public Closure $url,
        public Closure $count,
        public ?string $pulse = null,
    ) {}
}
