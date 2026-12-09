<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Domain;

/**
 * 注文状況 as a customer sees it (取引先ポータル, rule PP-03): the job's ステータス of 04. 受注入力 (SYSTEM_BRAIN APP_04
 * `ステータス_0`: 断裁作業中 / 断裁完了 / … / 作業完了 / 発送完了) folded into four steps — the internal work steps (断裁, 抜き,
 * 窓, 製袋, 糊, 内職) are never shown to the customer. A job whose quantity is fully sold (売上済数量 ≥ 数量) is 納品済
 * whatever its ステータス says.
 */
enum OrderStage: string
{
    case Received = 'received';
    case InProduction = 'in_production';
    case Produced = 'produced';
    case Shipped = 'shipped';
    case Delivered = 'delivered';

    public static function of(?string $status, ?float $quantity = null, ?float $soldQuantity = null): self
    {
        if ($quantity !== null && $quantity > 0 && $soldQuantity !== null && $soldQuantity >= $quantity) {
            return self::Delivered;
        }

        $status = trim((string) $status);

        return match (true) {
            $status === '' => self::Received,
            $status === '発送完了' => self::Shipped,
            $status === '作業完了' => self::Produced,
            default => self::InProduction,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Received => '受付済',
            self::InProduction => '製造中',
            self::Produced => '製造完了',
            self::Shipped => '発送済',
            self::Delivered => '納品済',
        };
    }

    /** Position on the progress bar (1 … 5). */
    public function step(): int
    {
        return match ($this) {
            self::Received => 1,
            self::InProduction => 2,
            self::Produced => 3,
            self::Shipped => 4,
            self::Delivered => 5,
        };
    }

    public function isOpen(): bool
    {
        return $this !== self::Shipped && $this !== self::Delivered;
    }

    /**
     * The ステータス values of 04. 受注入力 a stage covers (for filtering in the database).
     *
     * @return list<string>
     */
    public static function closedStatuses(): array
    {
        return ['発送完了'];
    }

    /** @return list<self> the steps of the progress bar, in order */
    public static function steps(): array
    {
        return self::cases();
    }
}
