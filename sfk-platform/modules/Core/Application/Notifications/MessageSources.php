<?php

declare(strict_types=1);

namespace Modules\Core\Application\Notifications;

use App\Models\User;

/**
 * Every kind of message a user answers, besides 社内メッセージ (user 2026-12-10): the メッセージ icon of the dashboard's top
 * bar lists them with 社内メッセージ, and its badge counts them all. A module adds its own (MessageSource) — the
 * 取引先ポータル's chats today, others later — without the messenger knowing it.
 */
final class MessageSources
{
    /** @var array<string, MessageSource> */
    private static array $sources = [];

    public static function register(MessageSource $source): void
    {
        self::$sources[$source->key] = $source;
    }

    /** @return list<MessageSource> */
    public static function forUser(?User $user): array
    {
        if (! $user instanceof User) {
            return [];
        }

        return array_values(array_filter(self::$sources, fn (MessageSource $source): bool => ($source->visibleTo)($user)));
    }

    /** @return array<string, int> key => what waits for the user */
    public static function counts(?User $user): array
    {
        $counts = [];
        foreach (self::forUser($user) as $source) {
            $counts[$source->key] = max(0, ($source->count)($user));
        }

        return $counts;
    }
}
