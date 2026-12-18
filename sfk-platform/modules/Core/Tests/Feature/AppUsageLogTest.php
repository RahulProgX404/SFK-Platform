<?php

/*
 * AppUsageLog::touch() (よく使うアプリ, 最近表示した項目): one statement per app screen — the first opening inserts, the next
 * ones add 1 and keep the last record opened (2026-11-11, fewer round trips to the database).
 */

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Apps\AppUsageLog;
use Modules\Core\Models\AppUsage;

it('counts the openings of an app and keeps the record opened last', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $log = app(AppUsageLog::class);

    $log->touch($user, 'order-entry');
    $log->touch($user, 'order-entry', $other);
    $log->touch($user, 'order-entry');
    $log->touch($user, 'sales-entry');
    $log->touch($other, 'order-entry');

    $usage = AppUsage::query()->where('user_id', $user->id)->where('app_code', 'order-entry')->sole();
    expect($usage->visits)->toBe(3)
        ->and($usage->last_visited_at)->not->toBeNull()
        // a screen without a record keeps the record opened before
        ->and($usage->record_id)->toBe($other->id)
        ->and($usage->record_type)->toBe($other->getMorphClass())
        ->and(AppUsage::query()->where('user_id', $user->id)->where('app_code', 'sales-entry')->value('visits'))->toBe(1)
        ->and(AppUsage::query()->where('user_id', $other->id)->value('visits'))->toBe(1)
        ->and(AppUsage::query()->count())->toBe(3);
});

it('reads a user\'s app usages once per request for よく使うアプリ and 最近表示した項目 (docs/performance.md)', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $at = fn (string $time) => now()->setTimeFromTimeString($time);
    AppUsage::query()->insert([
        ['user_id' => $user->id, 'app_code' => 'a', 'visits' => 2, 'last_visited_at' => $at('09:00')],
        ['user_id' => $user->id, 'app_code' => 'b', 'visits' => 5, 'last_visited_at' => $at('08:00')],
        ['user_id' => $user->id, 'app_code' => 'c', 'visits' => 2, 'last_visited_at' => $at('10:00')],
        ['user_id' => $user->id, 'app_code' => 'd', 'visits' => 0, 'last_visited_at' => null],
        ['user_id' => $other->id, 'app_code' => 'e', 'visits' => 9, 'last_visited_at' => $at('11:00')],
    ]);
    $log = app(AppUsageLog::class);

    DB::enableQueryLog();
    $mostUsed = $log->mostUsed($user, ['a', 'b', 'c', 'd'], 3);
    $recent = array_map(fn (AppUsage $usage): string => $usage->app_code, $log->recent($user, 5));
    $queries = count(DB::getQueryLog());

    expect($mostUsed)->toBe(['b', 'c', 'a'])                              // visits, then the latest
        ->and($log->mostUsed($user, ['a', 'd']))->toBe(['a', 'd'])         // only the given apps
        ->and($recent)->toBe(['c', 'a', 'b'])                              // never-opened rows left out
        ->and($queries)->toBe(1)
        ->and($log->mostUsedOrPopular($user, []))->toBe([])                // no apps: no query
        ->and(count(DB::getQueryLog()))->toBe(1);

    // an opening in the same request is seen at once
    $log->touch($user, 'a');
    expect($log->recent($user, 1)[0]->app_code)->toBe('a');
});
