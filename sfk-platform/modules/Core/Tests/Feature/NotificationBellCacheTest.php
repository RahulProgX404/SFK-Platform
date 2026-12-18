<?php

/*
 * The bell's unread count from the cache (caching pass 2026-12-18, docs/performance.md): no query on a page once it is
 * known, and every way a user's 通知 change — a new one, read / unread / deleted one by one, すべて既読にする, すべて削除,
 * the nightly prune — is seen on the very next count.
 */

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Application\Notifications\Notice;
use Modules\Core\Application\Notifications\NotificationKind;
use Modules\Core\Application\Notifications\NotificationKinds;
use Modules\Core\Application\Notifications\Notifier;
use Modules\Core\Application\Notifications\UnreadNotificationCount;
use Modules\Core\Livewire\NotificationBell;

beforeEach(function () {
    config(['core.reference_cache' => true]);
    app(NotificationKinds::class)->register(new NotificationKind(key: 'test.bell', label: 'テスト通知'));
    app()->forgetInstance(Notifier::class);
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    // the count the bell shows, and the count queries it took to draw the bell and answer
    $this->count = function (): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $count = Livewire::test(NotificationBell::class)->instance()->getUnreadNotificationsCount();
        $queries = count(array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'count(*)') && str_contains($query['query'], '"notifications"')));
        DB::disableQueryLog();

        return [$count, $queries];
    };
    $this->send = fn (User $to) => app(Notifier::class)->send(Notice::make('test.bell')->title('確認'), [$to]);
});

it('is the bell of every panel, still without polling and with the panel\'s trigger', function () {
    foreach (Filament::getPanels() as $panel) {
        if ($panel->hasDatabaseNotifications()) {
            expect($panel->getDatabaseNotificationsLivewireComponent())->toBe(NotificationBell::class);
        }
    }
    Filament::setCurrentPanel('erp');
    $bell = Livewire::test(NotificationBell::class)->instance();
    expect($bell->getPollingInterval())->toBeNull()
        ->and($bell->getTrigger()?->name())->toStartWith('filament-panels::components.');
});

it('counts once, then answers from the cache until the user\'s 通知 change', function () {
    ($this->send)($this->user);

    expect(($this->count)())->toBe([1, 1])
        ->and(($this->count)())->toBe([1, 0]);

    // another user's 通知 leave this count in the cache
    ($this->send)(User::factory()->create());
    expect(($this->count)())->toBe([1, 0]);

    ($this->send)($this->user);
    expect(($this->count)())->toBe([2, 1]);
});

it('sees 通知 read, unread and deleted in the bell, and すべて既読にする / すべて削除', function () {
    ($this->send)($this->user);
    ($this->send)($this->user);
    $id = (string) DatabaseNotification::query()->value('id');
    expect(($this->count)()[0])->toBe(2);

    Livewire::test(NotificationBell::class)->dispatch('markedNotificationAsRead', id: $id);
    expect(($this->count)()[0])->toBe(1);

    Livewire::test(NotificationBell::class)->dispatch('markedNotificationAsUnread', id: $id);
    expect(($this->count)()[0])->toBe(2);

    Livewire::test(NotificationBell::class)->dispatch('notificationClosed', id: $id);
    expect(($this->count)()[0])->toBe(1);

    ($this->send)($this->user);
    Livewire::test(NotificationBell::class)->call('markAllNotificationsAsRead');
    expect(($this->count)()[0])->toBe(0);

    DatabaseNotification::query()->update(['read_at' => null]);
    // a bulk update outside the bell is not seen by itself (none exists in the code): the user's version changes it
    UnreadNotificationCount::changed($this->user->id);
    expect(($this->count)()[0])->toBe(2);

    Livewire::test(NotificationBell::class)->call('clearNotifications');
    expect(($this->count)()[0])->toBe(0);
});

it('sees a 通知 marked read one by one (its model) and the nightly prune', function () {
    ($this->send)($this->user);
    expect(($this->count)()[0])->toBe(1);

    DatabaseNotification::query()->firstOrFail()->markAsRead();
    expect(($this->count)()[0])->toBe(0);

    // an unread 通知 older than a year is pruned
    $this->user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test', 'data' => ['format' => 'filament', 'title' => '古い']]);
    expect(($this->count)()[0])->toBe(1);
    DatabaseNotification::query()->whereNull('read_at')->update(['created_at' => now()->subYears(2)]);
    $this->artisan('core:notifications-prune')->assertSuccessful();
    expect(($this->count)()[0])->toBe(0);
});

it('never keeps a count of a 通知 rolled back, nor a count read before a commit', function () {
    expect(($this->count)()[0])->toBe(0);

    DB::transaction(function (): void {
        $this->user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test', 'data' => ['format' => 'filament', 'title' => '新しい']]);
        // inside the transaction that writes it: the count known before (its new version comes with the commit)
        expect(($this->count)())->toBe([0, 0]);
    });
    // after the commit a new version: read again (and drawn from the cache after that)
    expect(($this->count)())->toBe([1, 1])
        ->and(($this->count)())->toBe([1, 0]);

    try {
        DB::transaction(function (): void {
            ($this->send)($this->user);
            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }
    expect(($this->count)()[0])->toBe(1);
});

it('reads the database every time where the cache store is the database or the reference cache is off', function () {
    ($this->send)($this->user);
    config(['core.reference_cache' => false]);
    // drawing the bell and answering: a query each, every time
    expect(($this->count)())->toBe([1, 2])
        ->and(($this->count)())->toBe([1, 2]);

    config(['core.reference_cache' => true, 'cache.default' => 'database']);
    expect(UnreadNotificationCount::enabled())->toBeFalse();
});
