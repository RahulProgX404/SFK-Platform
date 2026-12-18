<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\PartnerPortal\Models\PartnerAccount;

/**
 * Which 取引先 use the portal. The saves of 納品書, 請求書, 受注 … ask it before they look for anyone to tell (PortalEvents):
 * one cache read, so a 取引先 without accounts — most of them — costs the company's screens no query. Forgotten when an
 * account changes (PartnerPortalServiceProvider).
 */
final class PartnerDirectory
{
    private const KEY = 'partner-portal:partners-with-accounts';

    /** Kept at most this long; an account change forgets it at once. */
    private const CACHE_SECONDS = 3600;

    /** @return array<int, true> partner ids with at least one account that can sign in */
    public static function partnerIds(): array
    {
        return Cache::remember(self::KEY, self::CACHE_SECONDS, fn (): array => array_fill_keys(
            PartnerAccount::query()->where('is_active', true)->whereNotNull('password')->distinct()->pluck('partner_id')
                ->map(fn (mixed $id): int => (int) $id)->all(),
            true,
        ));
    }

    public static function hasAccounts(?int $partnerId): bool
    {
        return $partnerId !== null && isset(self::partnerIds()[$partnerId]);
    }

    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }

    /**
     * The people of a 取引先 who are told: active, password set; billing kinds only those who see 請求・支払.
     *
     * @return Collection<int, PartnerAccount>
     */
    public static function recipients(int $partnerId, bool $billing = false): Collection
    {
        return PartnerAccount::query()
            ->where('partner_id', $partnerId)
            ->where('is_active', true)
            ->whereNotNull('password')
            ->when($billing, fn ($query) => $query->where('can_view_billing', true))
            ->get();
    }
}
