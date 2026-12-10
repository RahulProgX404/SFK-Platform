<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Modules\Core\Domain\Portal\PortalNoticeAudience;
use Modules\Core\Models\PortalNotice;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Models\PartnerAccount;
use Modules\PartnerPortal\Models\PartnerNotice;

/**
 * The お知らせ a 取引先 reads (PP-06, user 2026-12-10): the portal's own notices for its audience and the notices of
 * 共通管理 → お知らせ whose 公開先 is 取引先 or 全員 — one list, 重要 first, then the newest, in one query (UNION ALL).
 * A notice published or written after the account last opened お知らせ (`notices_seen_at`) is 新着; a sign-in with
 * 新着 opens お知らせ instead of the home page.
 */
final class NoticeFeed
{
    /** @return LengthAwarePaginator<int, NoticeEntry> */
    public function page(PartnerAccount $account, Partner $partner, int $perPage = 20): LengthAwarePaginator
    {
        $seenAt = $account->notices_seen_at;

        return $this->ordered($partner)->paginate($perPage)->through(fn (object $row): NoticeEntry => self::entry($row, $seenAt));
    }

    /** @return list<NoticeEntry> */
    public function latest(PartnerAccount $account, Partner $partner, int $limit): array
    {
        $seenAt = $account->notices_seen_at;

        return array_values($this->ordered($partner)->limit($limit)->get()
            ->map(fn (object $row): NoticeEntry => self::entry($row, $seenAt))->all());
    }

    /** Whether a notice shown now is newer than the account's last visit of お知らせ (any notice, before the first). */
    public function hasNew(PartnerAccount $account, Partner $partner): bool
    {
        $seenAt = $account->notices_seen_at;

        return self::newerThan(PartnerNotice::query()->visibleTo($partner), $seenAt)->exists()
            || self::newerThan(self::company(), $seenAt)->exists();
    }

    public function markSeen(PartnerAccount $account): void
    {
        $account->forceFill(['notices_seen_at' => now()])->saveQuietly();
    }

    /** A notice of 共通管理 → お知らせ shown to 取引先 now (404 otherwise). */
    public function companyNotice(int $id): PortalNotice
    {
        return self::company()->whereKey($id)->firstOrFail();
    }

    private function ordered(Partner $partner): QueryBuilder
    {
        $columns = ['id', 'title', 'is_important', 'published_at', 'created_at'];

        $portal = PartnerNotice::query()->visibleTo($partner)->toBase()
            ->select($columns)->selectRaw("'".NoticeEntry::PORTAL."' as source");
        $company = self::company()->toBase()
            ->select($columns)->selectRaw("'".NoticeEntry::COMPANY."' as source");

        return $portal->unionAll($company)
            ->orderByDesc('is_important')
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    /** @return Builder<PortalNotice> */
    private static function company(): Builder
    {
        $now = now();

        return PortalNotice::query()
            ->whereIn('audience', PortalNoticeAudience::partnerValues())
            ->where('published_at', '<=', $now)
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', $now));
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private static function newerThan(Builder $query, ?Carbon $seenAt): Builder
    {
        return $seenAt === null ? $query : $query->where(fn (Builder $q) => $q
            ->where('published_at', '>', $seenAt)
            ->orWhere('created_at', '>', $seenAt));
    }

    private static function entry(object $row, ?Carbon $seenAt): NoticeEntry
    {
        $published = Carbon::parse((string) $row->published_at);
        $created = $row->created_at === null ? null : Carbon::parse((string) $row->created_at);

        return new NoticeEntry(
            source: (string) $row->source,
            id: (int) $row->id,
            title: (string) $row->title,
            isImportant: (bool) $row->is_important,
            publishedAt: $published,
            isNew: $seenAt === null || $published->greaterThan($seenAt) || ($created !== null && $created->greaterThan($seenAt)),
        );
    }
}
