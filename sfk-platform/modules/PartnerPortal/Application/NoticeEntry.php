<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use Illuminate\Support\Carbon;

/** One row of the portal's お知らせ (NoticeFeed): a notice of the portal or one of 共通管理 → お知らせ for 取引先 / 全員. */
final readonly class NoticeEntry
{
    public const PORTAL = 'partner';

    public const COMPANY = 'company';

    public function __construct(
        public string $source,
        public int $id,
        public string $title,
        public bool $isImportant,
        public Carbon $publishedAt,
        public bool $isUnread,
    ) {}

    public function url(): string
    {
        return $this->source === self::COMPANY
            ? route('partner.notices.company', $this->id)
            : route('partner.notices.show', $this->id);
    }
}
