<?php

declare(strict_types=1);

namespace Modules\Core\Application\Realtime;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\History\HasRecordHistory;

/**
 * 「このレコードは更新されました」 (user 2026-12-18): when a record is open in user A's browser — its record page or its edit
 * page — and user B saves or deletes it, A's page says so and offers 再読み込み, before A reads or overwrites an old
 * copy.
 *
 * Every save / delete of an app record (models with HasRecordHistory — every app's record) stamps it in the cache after
 * its commit: a version, who did it (id + name, so the page needs no database) and when. The record and edit pages carry
 * a marker with the version they were drawn with and a signature of user + record (core::filament.record-watch); the
 * page pulse (GET /core/pulse/…, every few seconds, cache only) sends the signed records along and answers their stamps
 * (x.r); core::filament.record-watch-script compares them. Only users who opened the record get its stamp (the
 * signature), and a user's own saves are not announced to them (their page redraws itself with the new version).
 * Writes without model events (query-builder updates) stamp nothing. The cache is not shared between environments.
 */
final class RecordPulse
{
    private const KEY = 'sfk:pulse:record:';

    private const TTL_DAYS = 7;

    /** At most this many records per page pulse (a record page watches one). */
    public const MAX_PER_PULSE = 5;

    /** A record was saved or deleted: its new stamp once the write is committed. */
    public static function touched(Model $record, bool $deleted = false): void
    {
        if (! $record instanceof HasRecordHistory || $record->getKey() === null) {
            return;
        }

        $user = auth()->user();
        $stamp = [
            'v' => (string) Str::ulid(),
            'by' => $user instanceof User ? $user->id : null,
            'n' => $user instanceof User ? (string) $user->name : null,
            't' => now()->format('H:i'),
            'd' => $deleted,
        ];
        $key = self::key($record->getTable(), (string) $record->getKey());
        DB::afterCommit(fn () => Cache::put($key, $stamp, now()->addDays(self::TTL_DAYS)));
    }

    /** The version the record has now ('' while it has no stamp: never saved since the cache knows it). */
    public static function version(Model $record): string
    {
        $stamp = Cache::get(self::key($record->getTable(), (string) $record->getKey()));

        return is_array($stamp) && is_string($stamp['v'] ?? null) ? $stamp['v'] : '';
    }

    /** What a page sends with its pulse for the record: table:id:signature (the signature binds it to the user). */
    public static function watchKey(int $userId, Model $record): string
    {
        $record = $record->getTable().':'.$record->getKey();

        return $record.':'.self::signature($userId, $record);
    }

    /**
     * The stamps of the records a page watches (its pulse's `r`), for the user of the pulse: only correctly signed
     * keys, at most MAX_PER_PULSE; records without a stamp are left out.
     *
     * @return array<string, array{v: string, by: int|null, n: string|null, t: string, d: bool}> table:id => stamp
     */
    public static function forPulse(int $userId, string $watched): array
    {
        $stamps = [];
        foreach (array_slice(array_filter(explode(',', $watched)), 0, self::MAX_PER_PULSE) as $key) {
            if (preg_match('/^([a-z0-9_]{1,64}):([0-9A-Za-z-]{1,64}):([0-9a-f]{32})$/', $key, $part) !== 1) {
                continue;
            }
            $record = $part[1].':'.$part[2];
            if (! hash_equals(self::signature($userId, $record), $part[3])) {
                continue;
            }
            $stamp = Cache::get(self::KEY.$record);
            if (is_array($stamp) && is_string($stamp['v'] ?? null)) {
                $stamps[$record] = $stamp;
            }
        }

        return $stamps;
    }

    private static function signature(int $userId, string $record): string
    {
        return substr(hash_hmac('sha256', 'record-pulse|'.$userId.'|'.$record, (string) config('app.key')), 0, 32);
    }

    private static function key(string $table, string $id): string
    {
        return self::KEY.$table.':'.$id;
    }
}
