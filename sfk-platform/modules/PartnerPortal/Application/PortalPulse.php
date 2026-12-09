<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\PartnerPortal\Models\PartnerAccount;

/**
 * Real time of the 取引先ポータル without a WebSocket server (docs/realtime.md): a version per 取引先 in the cache, changed
 * after the commit whenever a message or a 通知 is written for it. Open portal pages ask it every few seconds at
 * GET /partner/pulse/{partner}/{account}/{key} — outside the web middleware (no session, no database: one cache read),
 * signed per account — and fetch what changed only when it moved. The staff side has one version for all chats.
 */
final class PortalPulse
{
    private const PREFIX = 'partner-portal:pulse:';

    private const STAFF = 'partner-portal:pulse:staff';

    public static function touch(int $partnerId): void
    {
        DB::afterCommit(fn () => Cache::forever(self::PREFIX.$partnerId, Str::random(10)));
    }

    public static function version(int $partnerId): string
    {
        return (string) Cache::get(self::PREFIX.$partnerId, '0');
    }

    public static function touchStaff(): void
    {
        DB::afterCommit(fn () => Cache::forever(self::STAFF, Str::random(10)));
    }

    public static function staffVersion(): string
    {
        return (string) Cache::get(self::STAFF, '0');
    }

    public static function signature(int $partnerId, int $accountId): string
    {
        return hash_hmac('sha1', 'partner-pulse|'.$partnerId.'|'.$accountId, (string) config('app.key'));
    }

    public static function url(PartnerAccount $account): string
    {
        return route('partner.pulse', [
            'partner' => $account->partner_id,
            'account' => $account->id,
            'key' => self::signature($account->partner_id, $account->id),
        ]);
    }
}
