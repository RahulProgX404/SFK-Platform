<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Orders\Models\Order;
use Modules\PartnerPortal\Domain\DocumentPublication;
use Modules\PartnerPortal\Domain\OrderStage;
use Modules\PartnerPortal\Domain\PartnerNotificationKind;
use Modules\PartnerPortal\Domain\PaymentState;
use Modules\Purchasing\Models\PaymentLine;
use Modules\Sales\Models\DeliveryNote;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\Receipt;
use Throwable;

/**
 * What the company's work tells the 取引先 (rule PP-07). On save (model events, PartnerPortalServiceProvider):
 * a 納品書 / 請求書 is published (PP-02) and a job's 注文状況 moves to another step (PP-03). Found by looking (scheduler,
 * `partner-portal:notify`): an invoice fully paid (入金確認) and a payment to a supplier (お支払い). Only 取引先 with
 * portal accounts cost anything (PartnerDirectory, one cache read); nothing here may break the company's save — a
 * failure is reported and skipped.
 */
final class PortalEvents
{
    public function __construct(private readonly PartnerNotifier $notifier) {}

    public function deliveryNoteSaved(DeliveryNote $note): void
    {
        // decided now: getOriginal() still holds the values before this save
        $partnerId = $note->customer_id;
        if (! PartnerDirectory::hasAccounts($partnerId)
            || ! DocumentPublication::becamePublished($note->getOriginal('send_status'), $note->send_status, $note->wasRecentlyCreated)) {
            return;
        }
        $this->safely(function () use ($note, $partnerId): void {
            $total = (int) $note->subtotal + (int) $note->tax_total;
            $this->notifier->send(
                (int) $partnerId,
                PartnerNotificationKind::DeliveryNote,
                '納品書 No.'.$note->number.' を発行しました',
                trim(($note->sold_on !== null ? '納品日 '.$note->sold_on->format('Y/m/d').'　' : '').($total > 0 ? '合計 ¥'.number_format($total) : '')),
                route('partner.delivery-notes.show', $note->id),
                PartnerNotificationKind::DeliveryNote->documentKey($note->id),
            );
        });
    }

    public function invoiceSaved(Invoice $invoice): void
    {
        $partnerId = $invoice->customer_id;
        if (! PartnerDirectory::hasAccounts($partnerId)
            || ! DocumentPublication::becamePublished($invoice->getOriginal('send_status'), $invoice->send_status, $invoice->wasRecentlyCreated)) {
            return;
        }
        $this->safely(function () use ($invoice, $partnerId): void {
            $this->notifier->send(
                (int) $partnerId,
                PartnerNotificationKind::Invoice,
                '請求書 No.'.$invoice->number.' を発行しました',
                trim(($invoice->invoiced_on !== null ? '請求日 '.$invoice->invoiced_on->format('Y/m/d').'　' : '').'今回御請求額 ¥'.number_format((int) $invoice->billed_total)),
                route('partner.invoices.show', $invoice->id),
                PartnerNotificationKind::Invoice->documentKey($invoice->id),
            );
        });
    }

    public function orderSaved(Order $order): void
    {
        $partnerId = $order->customer_id;
        // 注文状況 hidden for now (PP-13): nothing to tell
        if (! PortalFeatures::ordersShown() || ! PartnerDirectory::hasAccounts($partnerId) || $order->wasRecentlyCreated
            || ! $order->wasChanged(['status', 'sold_quantity'])) {
            return;
        }
        $quantity = $order->quantity === null ? null : (float) $order->quantity;
        $soldBefore = $order->getOriginal('sold_quantity');
        $before = OrderStage::of($order->getOriginal('status'), $quantity, $soldBefore === null ? null : (float) $soldBefore);
        $after = OrderStage::of($order->status, $quantity, (float) $order->getAttribute('sold_quantity'));
        // told when the job moves forward (a correction back is not news)
        if ($after->step() <= $before->step()) {
            return;
        }
        $this->safely(function () use ($order, $partnerId, $after): void {
            $this->notifier->send(
                (int) $partnerId,
                PartnerNotificationKind::OrderStatus,
                'ご注文 '.$order->order_number.' が「'.$after->label().'」になりました',
                $order->product_name,
                route('partner.orders.show', $order->id),
                'order:'.$order->id.':'.$after->value,
            );
        });
    }

    /**
     * Found by looking (every few minutes): invoices of portal customers whose 入金 now covers them (入金確認) and payments
     * to portal suppliers (お支払い) of the last days. Each is told once (once keys).
     *
     * @return int notifications written
     */
    public function scan(?DateTimeImmutable $since = null): int
    {
        $partnerIds = array_keys(PartnerDirectory::partnerIds());
        if ($partnerIds === []) {
            return 0;
        }
        $since ??= new DateTimeImmutable('-3 days');
        $told = 0;

        $receipts = Receipt::query()
            ->whereIn('customer_id', $partnerIds)
            ->whereNotNull('invoice_id')
            ->where('updated_at', '>=', $since->format('Y-m-d H:i:s'))
            ->where('billed_amount', '>', 0)
            ->whereColumn('settled_amount', '>=', 'billed_amount')
            ->with('invoice:id,number,send_status')
            ->get();
        foreach ($receipts as $receipt) {
            $invoice = $receipt->invoice;
            if ($invoice === null || ! DocumentPublication::isPublished($invoice->send_status)
                || PaymentState::of((int) $receipt->billed_amount, (int) $receipt->settled_amount, null, new DateTimeImmutable) !== PaymentState::Paid) {
                continue;
            }
            $told += $this->notifier->send(
                $receipt->customer_id,
                PartnerNotificationKind::Receipt,
                '請求書 No.'.$invoice->number.' のご入金を確認しました',
                'ご入金額 ¥'.number_format((int) $receipt->settled_amount).'　ありがとうございました。',
                route('partner.invoices.show', $invoice->id),
                'receipt:'.$invoice->id,
            );
        }

        $lines = PaymentLine::query()
            ->whereIn('supplier_id', $partnerIds)
            ->where('created_at', '>=', $since->format('Y-m-d H:i:s'))
            ->where('amount', '>', 0)
            ->with('payment:id,paid_on')
            ->get();
        foreach ($lines as $line) {
            $date = $line->withdrawn_on ?? $line->payment->paid_on;
            $told += $this->notifier->send(
                (int) $line->supplier_id,
                PartnerNotificationKind::Payment,
                $date->format('Y/m/d').' にお支払いしました',
                '¥'.number_format($line->amount).'（'.$line->method.'）',
                route('partner.payments'),
                'payment_line:'.$line->id,
            );
        }

        return $told;
    }

    private function safely(callable $work): void
    {
        try {
            // after the save's transaction: the company's save never waits for, or fails with, the portal
            DB::afterCommit(function () use ($work): void {
                try {
                    $work();
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
