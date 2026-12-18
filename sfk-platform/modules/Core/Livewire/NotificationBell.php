<?php

declare(strict_types=1);

namespace Modules\Core\Livewire;

use Filament\Livewire\DatabaseNotifications;
use Livewire\Attributes\On;
use Modules\Core\Application\Notifications\UnreadNotificationCount;

/**
 * The bell of every panel (Filament's panel component of the database notifications, so trigger and polling stay as the
 * panel says): its unread count comes from the cache (UnreadNotificationCount) instead of a query on every page, and its
 * bulk updates — which change the rows without model events — tell the cache that the user's 通知 changed. The listeners (#[On]) are repeated: PHP attributes are not
 * inherited by an overriding method.
 */
final class NotificationBell extends DatabaseNotifications
{
    public function getUnreadNotificationsCount(): int
    {
        $user = $this->getUser();
        if ($user === null) {
            return parent::getUnreadNotificationsCount();
        }

        return UnreadNotificationCount::remember((int) $user->getAuthIdentifier(), fn (): int => parent::getUnreadNotificationsCount());
    }

    #[On('notificationClosed')]
    public function removeNotification(string $id): void
    {
        parent::removeNotification($id);
        $this->changed();
    }

    #[On('markedNotificationAsRead')]
    public function markNotificationAsRead(string $id): void
    {
        parent::markNotificationAsRead($id);
        $this->changed();
    }

    #[On('markedNotificationAsUnread')]
    public function markNotificationAsUnread(string $id): void
    {
        parent::markNotificationAsUnread($id);
        $this->changed();
    }

    public function clearNotifications(): void
    {
        parent::clearNotifications();
        $this->changed();
    }

    public function markAllNotificationsAsRead(): void
    {
        parent::markAllNotificationsAsRead();
        $this->changed();
    }

    private function changed(): void
    {
        $user = $this->getUser();
        if ($user !== null) {
            UnreadNotificationCount::changed((int) $user->getAuthIdentifier());
        }
    }
}
