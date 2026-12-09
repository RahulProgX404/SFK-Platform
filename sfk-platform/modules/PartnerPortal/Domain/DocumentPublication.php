<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Domain;

/**
 * Which 納品書 / 請求書 a customer sees on the portal (rule PP-02): only issued ones — 送付 (SYSTEM_BRAIN APP_10 / APP_11,
 * 未 / 未送済 / 済, BP-06) other than 未. A document still being prepared (送付 未) is never shown, so a customer never
 * downloads a draft; marking it 未送済 or 済 publishes it and sends the customer a 通知.
 */
final class DocumentPublication
{
    /** 送付 values of a published document */
    public const PUBLISHED = ['未送済', '済'];

    public static function isPublished(?string $sendStatus): bool
    {
        return in_array($sendStatus, self::PUBLISHED, true);
    }

    /** The document became visible with this change (new and published, or 未 → published). */
    public static function becamePublished(?string $before, ?string $after, bool $isNew): bool
    {
        return self::isPublished($after) && ($isNew || ! self::isPublished($before));
    }
}
