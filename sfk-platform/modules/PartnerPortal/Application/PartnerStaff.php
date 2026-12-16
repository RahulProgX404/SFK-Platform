<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Cache\DataCache;
use Modules\Core\Domain\People\EmploymentStatus;

/**
 * The 自社担当者 of a 取引先 (01. 取引先マスタ, `partner_staff`) in its chat (user 2026-12-15, PP-05): the 取引先 writes to
 * one of them or to all of them, and they read and answer the chat of the 取引先 they are 担当 of — besides the
 * administrators, who answer every chat. Who may open a chat is always asked of the database (`isAssigned()`); only
 * whether the メッセージ menu shows 取引先メッセージ to a user is cached (`answersAny()`).
 */
final class PartnerStaff
{
    /**
     * The 担当者 of a 取引先 who can sign in, by name: the 宛先 the 取引先 chooses from.
     *
     * @return Collection<int, User>
     */
    public static function forPartner(int $partnerId): Collection
    {
        return User::query()
            ->whereIn('id', DB::table('partner_staff')->where('partner_id', $partnerId)->select('user_id'))
            ->whereIn('employment_status', self::signInStatuses())
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    public static function isAssigned(User $user, int $partnerId): bool
    {
        return DB::table('partner_staff')->where('partner_id', $partnerId)->where('user_id', $user->id)->exists();
    }

    /** @return list<int> the 取引先 the user is 担当 of */
    public static function partnerIdsOf(User $user): array
    {
        return DB::table('partner_staff')->where('user_id', $user->id)->pluck('partner_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * Is the user 担当 of a 取引先 that uses the portal (has an account)? — the 取引先メッセージ menu and the page. One cache
     * read (DataCache; a change of the 取引先's 担当者 saves the 取引先, which bumps it).
     */
    public static function answersAny(User $user): bool
    {
        $partners = array_keys(PartnerDirectory::partnerIds());
        if ($partners === []) {
            return false;
        }
        sort($partners);

        return DataCache::remember(
            'partner-portal:answers:'.$user->id.':'.md5(implode(',', $partners)),
            fn (): bool => DB::table('partner_staff')->where('user_id', $user->id)->whereIn('partner_id', $partners)->exists(),
        );
    }

    /** @return list<string> */
    private static function signInStatuses(): array
    {
        return array_values(array_map(
            fn (EmploymentStatus $status): string => $status->value,
            array_filter(EmploymentStatus::cases(), fn (EmploymentStatus $status): bool => $status->canSignIn()),
        ));
    }
}
