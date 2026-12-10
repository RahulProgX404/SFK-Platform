<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use Modules\Core\Models\PortalNotice;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Domain\NoticeAudience;
use Modules\PartnerPortal\Domain\PartnerNotificationKind;
use Modules\PartnerPortal\Models\PartnerNotice;

/**
 * Publication of the portal's お知らせ (rule PP-06): once its 掲載開始 has come, the people of every 取引先 in its audience
 * get a 通知 (once — `notified_at`). Called when an administrator saves a notice and by the scheduler for later dates.
 */
final class NoticePublisher
{
    public function __construct(private readonly PartnerNotifier $notifier) {}

    public function publish(PartnerNotice $notice): int
    {
        if ($notice->notified_at !== null || $notice->published_at->isFuture()
            || ($notice->expires_at !== null && ! $notice->expires_at->isFuture())) {
            return 0;
        }

        $partnerIds = array_keys(PartnerDirectory::partnerIds());
        $query = Partner::query()->whereIn('id', $partnerIds);
        match ($notice->audience) {
            NoticeAudience::All => null,
            NoticeAudience::Customers => $query->where('is_customer', true),
            NoticeAudience::Suppliers => $query->where('is_supplier', true),
            NoticeAudience::Partner => $query->whereKey($notice->partner_id),
        };

        $told = 0;
        foreach ($query->pluck('id') as $partnerId) {
            $told += $this->notifier->send(
                (int) $partnerId,
                PartnerNotificationKind::Notice,
                ($notice->is_important ? '【重要】' : '').'お知らせ: '.$notice->title,
                null,
                route('partner.notices.show', $notice),
                'notice:'.$notice->id,
            );
        }

        $notice->forceFill(['notified_at' => now()])->saveQuietly();

        return $told;
    }

    /**
     * A notice of 共通管理 → お知らせ for 取引先 / 全員 (user 2026-12-10): every 取引先 with accounts is told, once — called by
     * Core PortalNoticePublisher at its 掲載開始.
     */
    public function publishCompany(PortalNotice $notice): int
    {
        if (! $notice->audience->forPartners()) {
            return 0;
        }

        $told = 0;
        foreach (array_keys(PartnerDirectory::partnerIds()) as $partnerId) {
            $told += $this->notifier->send(
                (int) $partnerId,
                PartnerNotificationKind::Notice,
                ($notice->is_important ? '【重要】' : '').'お知らせ: '.$notice->title,
                null,
                route('partner.notices.company', $notice),
                'company-notice:'.$notice->id,
            );
        }

        return $told;
    }

    /** Notices whose 掲載開始 came since (scheduler, every few minutes). */
    public function publishDue(): int
    {
        $told = 0;
        PartnerNotice::query()
            ->whereNull('notified_at')
            ->where('published_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->each(function (PartnerNotice $notice) use (&$told): void {
                $told += $this->publish($notice);
            });

        return $told;
    }
}
