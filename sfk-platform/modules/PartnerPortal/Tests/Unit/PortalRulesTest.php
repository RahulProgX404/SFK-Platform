<?php

/* Rules of the 取引先ポータル (docs/partner-portal.md): PP-02 publication, PP-03 注文状況, PP-04 支払期限 and 入金状況. */

use Modules\PartnerPortal\Domain\DocumentPublication;
use Modules\PartnerPortal\Domain\NoticeAudience;
use Modules\PartnerPortal\Domain\OrderStage;
use Modules\PartnerPortal\Domain\PaymentState;
use Modules\PartnerPortal\Domain\PaymentTerms;

it('folds the work steps of 04. 受注入力 into the customer\'s 注文状況 (PP-03)', function (?string $status, ?float $quantity, ?float $sold, OrderStage $stage) {
    expect(OrderStage::of($status, $quantity, $sold))->toBe($stage);
})->with([
    'nothing started' => [null, 1000.0, 0.0, OrderStage::Received],
    'cutting' => ['断裁作業中', 1000.0, 0.0, OrderStage::InProduction],
    'bag making' => ['製袋完了', 1000.0, 0.0, OrderStage::InProduction],
    'done' => ['作業完了', 1000.0, 0.0, OrderStage::Produced],
    'shipped' => ['発送完了', 1000.0, 0.0, OrderStage::Shipped],
    'fully sold' => ['製袋作業中', 1000.0, 1000.0, OrderStage::Delivered],
    'partly sold' => ['作業完了', 1000.0, 400.0, OrderStage::Produced],
    'no quantity' => ['作業完了', null, 10.0, OrderStage::Produced],
]);

it('publishes 納品書 / 請求書 once they are sent (PP-02)', function () {
    expect(DocumentPublication::isPublished('未'))->toBeFalse()
        ->and(DocumentPublication::isPublished('未送済'))->toBeTrue()
        ->and(DocumentPublication::isPublished('済'))->toBeTrue()
        ->and(DocumentPublication::becamePublished('未', '未送済', false))->toBeTrue()
        ->and(DocumentPublication::becamePublished('未送済', '済', false))->toBeFalse()
        ->and(DocumentPublication::becamePublished(null, '済', true))->toBeTrue()
        ->and(DocumentPublication::becamePublished(null, '未', true))->toBeFalse();
});

it('puts the 支払期限 on the customer\'s 回収予定 (PP-04)', function (?string $month, ?string $day, string $due) {
    expect(PaymentTerms::dueOn(new DateTimeImmutable('2026-01-31'), $month, $day)?->format('Y-m-d'))->toBe($due);
})->with([
    ['当月', '末日', '2026-01-31'],
    ['翌月', '末日', '2026-02-28'],
    ['翌月', '25日', '2026-02-25'],
    ['翌々月', '31日', '2026-03-31'],
    [null, null, '2026-02-28'],
]);

it('tells 未入金 / 一部入金 / 期限超過 / 入金済 apart (PP-04)', function () {
    $today = new DateTimeImmutable('2026-12-08');
    $later = new DateTimeImmutable('2026-12-31');
    $past = new DateTimeImmutable('2026-11-30');

    expect(PaymentState::of(1000, 0, $later, $today))->toBe(PaymentState::Unpaid)
        ->and(PaymentState::of(1000, 400, $later, $today))->toBe(PaymentState::Partial)
        ->and(PaymentState::of(1000, 400, $past, $today))->toBe(PaymentState::Overdue)
        ->and(PaymentState::of(1000, 1000, $past, $today))->toBe(PaymentState::Paid)
        ->and(PaymentState::of(0, 0, $past, $today))->toBe(PaymentState::NothingDue)
        ->and(PaymentState::Overdue->isOutstanding())->toBeTrue()
        ->and(PaymentState::Paid->isOutstanding())->toBeFalse();
});

it('addresses notices to all, customers, suppliers or one 取引先 (PP-06)', function () {
    expect(NoticeAudience::All->includes(false, true, 5, null))->toBeTrue()
        ->and(NoticeAudience::Customers->includes(false, true, 5, null))->toBeFalse()
        ->and(NoticeAudience::Suppliers->includes(false, true, 5, null))->toBeTrue()
        ->and(NoticeAudience::Partner->includes(true, false, 5, 5))->toBeTrue()
        ->and(NoticeAudience::Partner->includes(true, false, 5, 6))->toBeFalse();
});
