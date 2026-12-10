<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Domain\Portal\PortalNoticeAudience;
use Modules\Core\Models\PortalNotice;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Models\PartnerAccount;
use Modules\PartnerPortal\Models\PartnerNotice;

/**
 * The お知らせ a 取引先 reads (PP-06, user 2026-12-10): the portal's own notices for its audience and the notices of
 * 共通管理 → お知らせ whose 公開先 is 取引先 or 全員 — one list, 重要 first, then the newest, in one query (UNION ALL).
 * Each is 未読 for an account until it opens it (`partner_notice_reads`): the お知らせ tab shows how many, and a sign-in
 * with one opens お知らせ instead of the home page.
 */
final class NoticeFeed
{
    private const READS = 'partner_notice_reads';

    /** @return LengthAwarePaginator<int, NoticeEntry> */
    public function page(PartnerAccount $account, Partner $partner, int $perPage = 20): LengthAwarePaginator
    {
        return $this->ordered($account, $partner)->paginate($perPage)->through(fn (object $row): NoticeEntry => self::entry($row));
    }

    /** @return list<NoticeEntry> */
    public function latest(PartnerAccount $account, Partner $partner, int $limit): array
    {
        return array_values($this->ordered($account, $partner)->limit($limit)->get()
            ->map(fn (object $row): NoticeEntry => self::entry($row))->all());
    }

    /** 未読 notices shown now — one query (both counts in one UNION ALL). */
    public function unreadCount(PartnerAccount $account, Partner $partner): int
    {
        $portal = self::unread(PartnerNotice::query()->visibleTo($partner), $account, 'partner_notice_id', 'partner_notices')
            ->toBase()->selectRaw('count(*) as aggregate');
        $company = self::unread(self::company(), $account, 'portal_notice_id', 'portal_notices')
            ->toBase()->selectRaw('count(*) as aggregate');

        return (int) $portal->unionAll($company)->get()->sum(fn (object $row): int => (int) $row->aggregate);
    }

    public function markRead(PartnerAccount $account, PartnerNotice|PortalNotice $notice): void
    {
        DB::table(self::READS)->insertOrIgnore([
            'partner_account_id' => $account->id,
            ($notice instanceof PartnerNotice ? 'partner_notice_id' : 'portal_notice_id') => $notice->id,
            'read_at' => now(),
        ]);
    }

    /** すべて既読にする: every notice shown now. */
    public function markAllRead(PartnerAccount $account, Partner $partner): void
    {
        $now = now();
        $rows = [];
        foreach (self::unread(PartnerNotice::query()->visibleTo($partner), $account, 'partner_notice_id', 'partner_notices')->pluck('id') as $id) {
            $rows[] = ['partner_account_id' => $account->id, 'partner_notice_id' => (int) $id, 'portal_notice_id' => null, 'read_at' => $now];
        }
        foreach (self::unread(self::company(), $account, 'portal_notice_id', 'portal_notices')->pluck('id') as $id) {
            $rows[] = ['partner_account_id' => $account->id, 'partner_notice_id' => null, 'portal_notice_id' => (int) $id, 'read_at' => $now];
        }
        if ($rows !== []) {
            DB::table(self::READS)->insertOrIgnore($rows);
        }
    }

    /** A notice of 共通管理 → お知らせ shown to 取引先 now (404 otherwise). */
    public function companyNotice(int $id): PortalNotice
    {
        return self::company()->whereKey($id)->firstOrFail();
    }

    private function ordered(PartnerAccount $account, Partner $partner): QueryBuilder
    {
        $columns = ['id', 'title', 'is_important', 'published_at'];

        $portal = PartnerNotice::query()->visibleTo($partner)->toBase()
            ->select($columns)
            ->selectRaw("'".NoticeEntry::PORTAL."' as source")
            ->selectRaw(self::readFlag('partner_notice_id', 'partner_notices'), [$account->id]);
        $company = self::company()->toBase()
            ->select($columns)
            ->selectRaw("'".NoticeEntry::COMPANY."' as source")
            ->selectRaw(self::readFlag('portal_notice_id', 'portal_notices'), [$account->id]);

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
    private static function unread(Builder $query, PartnerAccount $account, string $column, string $table): Builder
    {
        return $query->whereNotExists(fn (QueryBuilder $read) => $read->selectRaw('1')
            ->from(self::READS)
            ->where(self::READS.'.partner_account_id', $account->id)
            ->whereColumn(self::READS.'.'.$column, $table.'.id'));
    }

    private static function readFlag(string $column, string $table): string
    {
        return 'exists(select 1 from '.self::READS.' where '.self::READS.'.partner_account_id = ? and '.self::READS.'.'.$column.' = '.$table.'.id) as is_read';
    }

    private static function entry(object $row): NoticeEntry
    {
        return new NoticeEntry(
            source: (string) $row->source,
            id: (int) $row->id,
            title: (string) $row->title,
            isImportant: (bool) $row->is_important,
            publishedAt: Carbon::parse((string) $row->published_at),
            isUnread: ! (bool) $row->is_read,
        );
    }
}
