<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use DateTimeImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\MasterData\Models\Partner;
use Modules\Orders\Models\Order;
use Modules\PartnerPortal\Domain\DocumentPublication;
use Modules\PartnerPortal\Domain\OrderStage;
use Modules\PartnerPortal\Domain\PaymentState;
use Modules\PartnerPortal\Domain\PaymentTerms;
use Modules\PartnerPortal\Models\PartnerNotice;
use Modules\Purchasing\Models\PayableMonth;
use Modules\Purchasing\Models\PaymentLine;
use Modules\Purchasing\Models\Purchase;
use Modules\Sales\Domain\Receivables\ReceivableBasis;
use Modules\Sales\Models\DeliveryNote;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\ReceivableMonth;
use Modules\Sales\Models\Sale;

/**
 * What a 取引先 reads on its portal (rule PP-01: every query here is narrowed to that 取引先 — never anything of another
 * one, and never internal figures: costs, profit, the work steps, staff notes). 得意先: 注文状況 (04. 受注入力), 納品書
 * (10, published only — PP-02), 請求書 with 入金状況 and 支払期限 (11 / 21, PP-04) and 取引明細 (23-2 売掛管理(締日別)).
 * 仕入先: 納品(仕入)実績 (05), お支払い (07) and 買掛残高 (23B). Lists are paged (partner-portal.page_size).
 */
final class PortalData
{
    public function pageSize(): int
    {
        return (int) config('partner-portal.page_size', 30);
    }

    // ---- 得意先 -------------------------------------------------------------------------------------------------

    /**
     * @param  'open'|'done'|'all'  $filter
     * @return LengthAwarePaginator<int, Order>
     */
    public function orders(Partner $partner, string $filter, ?string $search): LengthAwarePaginator
    {
        return $this->ordersQuery($partner)
            ->when($filter === 'open', fn (Builder $query) => $query
                ->where(fn (Builder $q) => $q->whereNull('status')->orWhereNotIn('status', OrderStage::closedStatuses()))
                ->where(fn (Builder $q) => $q->where('quantity', '<=', 0)->orWhereNull('quantity')->orWhereColumn('sold_quantity', '<', 'quantity')))
            ->when($filter === 'done', fn (Builder $query) => $query
                ->where(fn (Builder $q) => $q->whereIn('status', OrderStage::closedStatuses())
                    ->orWhere(fn (Builder $s) => $s->where('quantity', '>', 0)->whereColumn('sold_quantity', '>=', 'quantity'))))
            ->when(filled($search), fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('order_number', 'like', '%'.$search.'%')
                ->orWhere('product_name', 'like', '%'.$search.'%')))
            ->orderByDesc('order_date')->orderByDesc('id')
            ->paginate($this->pageSize())
            ->withQueryString();
    }

    public function order(Partner $partner, int $id): Order
    {
        return $this->ordersQuery($partner)->whereKey($id)->firstOrFail();
    }

    /**
     * 納品 of a job: its sales (売上日, 数量) with the published 納品書 they are on.
     *
     * @return Collection<int, Sale>
     */
    public function orderDeliveries(Partner $partner, Order $order): Collection
    {
        return Sale::query()
            ->where('customer_id', $partner->id)
            ->where('order_id', $order->id)
            ->with(['deliveryNote' => fn ($query) => $query->select('id', 'number', 'send_status')])
            ->orderBy('sold_on')->orderBy('id')
            ->get(['id', 'sold_on', 'product_name', 'quantity', 'unit', 'delivery_note_id', 'delivery_due_on']);
    }

    /** @return LengthAwarePaginator<int, DeliveryNote> */
    public function deliveryNotes(Partner $partner, ?string $search, ?string $month): LengthAwarePaginator
    {
        return $this->deliveryNotesQuery($partner)
            ->when(filled($search), fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('number', 'like', '%'.$search.'%')
                ->orWhereHas('lines', fn (Builder $line) => $line->where('product_name', 'like', '%'.$search.'%')->orWhere('order_number', 'like', '%'.$search.'%'))))
            ->when($this->monthRange($month), fn (Builder $query, array $range) => $query->whereBetween('sold_on', $range))
            ->withCount('lines')
            ->orderByDesc('sold_on')->orderByDesc('id')
            ->paginate($this->pageSize())
            ->withQueryString();
    }

    public function deliveryNote(Partner $partner, int $id): DeliveryNote
    {
        return $this->deliveryNotesQuery($partner)->whereKey($id)->with('lines')->firstOrFail();
    }

    /**
     * @param  'outstanding'|'paid'|'all'  $filter
     * @return LengthAwarePaginator<int, Invoice>
     */
    public function invoices(Partner $partner, string $filter, ?string $month): LengthAwarePaginator
    {
        return $this->invoicesQuery($partner)
            ->when($filter === 'outstanding', fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->whereDoesntHave('receipt')
                ->orWhereHas('receipt', fn (Builder $r) => $r->whereColumn('settled_amount', '<', 'billed_amount'))))
            ->when($filter === 'paid', fn (Builder $query) => $query->whereHas('receipt', fn (Builder $r) => $r->whereColumn('settled_amount', '>=', 'billed_amount')))
            ->when($this->monthRange($month), fn (Builder $query, array $range) => $query->whereBetween('invoiced_on', $range))
            ->with('receipt:id,invoice_id,billed_amount,settled_amount')
            ->orderByDesc('invoiced_on')->orderByDesc('id')
            ->paginate($this->pageSize())
            ->withQueryString();
    }

    public function invoice(Partner $partner, int $id): Invoice
    {
        return $this->invoicesQuery($partner)->whereKey($id)->with(['lines', 'receipt.lines'])->firstOrFail();
    }

    /**
     * 請求金額, 入金済, 残額, 支払期限 and 入金状況 of an invoice (rule PP-04).
     *
     * @return array{billed: int, settled: int, remaining: int, due: DateTimeImmutable|null, state: PaymentState}
     */
    public function payment(Partner $partner, Invoice $invoice, ?DateTimeImmutable $today = null): array
    {
        $receipt = $invoice->relationLoaded('receipt') ? $invoice->getRelation('receipt') : $invoice->receipt;
        $billed = $receipt !== null ? (int) $receipt->billed_amount : (int) $invoice->subtotal + (int) $invoice->tax_total;
        $settled = $receipt !== null ? (int) $receipt->settled_amount : 0;
        $due = PaymentTerms::dueOn(
            $invoice->invoiced_on === null ? null : DateTimeImmutable::createFromInterface($invoice->invoiced_on),
            ($month = $partner->getAttribute('collection_month')) instanceof \BackedEnum ? (string) $month->value : (is_string($month) ? $month : null),
            (string) $partner->getAttribute('collection_day'),
        );
        $today ??= new DateTimeImmutable('today');

        return [
            'billed' => $billed,
            'settled' => $settled,
            'remaining' => max(0, $billed - $settled),
            'due' => $due,
            'state' => PaymentState::of($billed, $settled, $due, $today),
        ];
    }

    /**
     * 取引明細: the months of 23-2. 売掛管理(締日別) (BR-AR-03), newest first.
     *
     * @return Collection<int, ReceivableMonth>
     */
    public function statement(Partner $partner): Collection
    {
        return ReceivableMonth::query()
            ->where('customer_id', $partner->id)
            ->where('basis', ReceivableBasis::Cycle->value)
            ->orderByDesc('year_month')
            ->limit((int) config('partner-portal.statement_months', 24))
            ->get();
    }

    // ---- 仕入先 -------------------------------------------------------------------------------------------------

    /** @return LengthAwarePaginator<int, Purchase> */
    public function purchases(Partner $partner, ?string $search, ?string $month): LengthAwarePaginator
    {
        return Purchase::query()
            ->where('supplier_id', $partner->id)
            ->with('order:id,order_number')
            ->when(filled($search), fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('purchase_number', 'like', '%'.$search.'%')
                ->orWhere('product_name', 'like', '%'.$search.'%')))
            ->when($this->monthRange($month), fn (Builder $query, array $range) => $query->whereBetween('purchased_on', $range))
            ->orderByDesc('purchased_on')->orderByDesc('id')
            ->paginate($this->pageSize())
            ->withQueryString();
    }

    /** @return LengthAwarePaginator<int, PaymentLine> */
    public function payments(Partner $partner): LengthAwarePaginator
    {
        return PaymentLine::query()
            ->where('supplier_id', $partner->id)
            ->with('payment:id,paid_on')
            ->orderByDesc('withdrawn_on')->orderByDesc('id')
            ->paginate($this->pageSize())
            ->withQueryString();
    }

    /** @return Collection<int, PayableMonth> 買掛 by month (23B), newest first */
    public function payables(Partner $partner): Collection
    {
        return PayableMonth::query()
            ->where('supplier_id', $partner->id)
            ->orderByDesc('year_month')
            ->limit((int) config('partner-portal.statement_months', 24))
            ->get();
    }

    // ---- ホーム ---------------------------------------------------------------------------------------------------

    /**
     * The figures of the home page — a handful of aggregate queries, only for the parts the account may see.
     *
     * @return array<string, mixed>
     */
    public function summary(Partner $partner, bool $billing): array
    {
        $today = new DateTimeImmutable('today');
        $monthStart = $today->modify('first day of this month')->format('Y-m-d');
        $summary = [];

        if ($partner->is_customer) {
            $orders = $this->ordersQuery($partner)
                ->where(fn (Builder $q) => $q->whereNull('status')->orWhereNotIn('status', OrderStage::closedStatuses()))
                ->where(fn (Builder $q) => $q->where('quantity', '<=', 0)->orWhereNull('quantity')->orWhereColumn('sold_quantity', '<', 'quantity'));
            $summary['open_orders'] = (clone $orders)->count();
            $summary['due_soon'] = (clone $orders)->whereBetween('due_date', [$today->format('Y-m-d'), $today->modify('+7 days')->format('Y-m-d')])->count();
            $summary['recent_orders'] = (clone $orders)->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderByDesc('id')->limit(5)->get();
            $summary['month_deliveries'] = $this->deliveryNotesQuery($partner)->where('sold_on', '>=', $monthStart)->count();
            $summary['recent_documents'] = $this->deliveryNotesQuery($partner)->orderByDesc('sold_on')->orderByDesc('id')->limit(5)->get();

            if ($billing) {
                $open = $this->invoicesQuery($partner)
                    ->with('receipt:id,invoice_id,billed_amount,settled_amount')
                    ->where(fn (Builder $q) => $q->whereDoesntHave('receipt')
                        ->orWhereHas('receipt', fn (Builder $r) => $r->whereColumn('settled_amount', '<', 'billed_amount')))
                    ->orderBy('invoiced_on')
                    ->limit(200)
                    ->get();
                $outstanding = 0;
                $overdue = 0;
                $count = 0;
                $next = null;
                foreach ($open as $invoice) {
                    $payment = $this->payment($partner, $invoice, $today);
                    if (! $payment['state']->isOutstanding()) {
                        continue;
                    }
                    $count++;
                    $outstanding += $payment['remaining'];
                    if ($payment['state'] === PaymentState::Overdue) {
                        $overdue += $payment['remaining'];
                    } elseif ($payment['due'] !== null && ($next === null || $payment['due'] < $next['due'])) {
                        $next = ['due' => $payment['due'], 'amount' => $payment['remaining'], 'number' => $invoice->number];
                    }
                }
                $summary['outstanding'] = $outstanding;
                $summary['outstanding_count'] = $count;
                $summary['overdue'] = $overdue;
                $summary['next_due'] = $next;
                $summary['balance'] = ReceivableMonth::query()->where('customer_id', $partner->id)
                    ->where('basis', ReceivableBasis::Cycle->value)->orderByDesc('year_month')->value('closing_balance');
            }
        }

        if ($partner->is_supplier) {
            $summary['month_purchases'] = (int) Purchase::query()->where('supplier_id', $partner->id)->where('purchased_on', '>=', $monthStart)->sum('total');
            $summary['month_purchase_count'] = Purchase::query()->where('supplier_id', $partner->id)->where('purchased_on', '>=', $monthStart)->count();
            if ($billing) {
                $summary['last_payment'] = PaymentLine::query()->where('supplier_id', $partner->id)->orderByDesc('withdrawn_on')->orderByDesc('id')->first();
                $summary['payable'] = PayableMonth::query()->where('supplier_id', $partner->id)->orderByDesc('year_month')->value('closing_balance');
            }
        }

        $summary['notices'] = PartnerNotice::query()->visibleTo($partner)
            ->orderByDesc('is_important')->orderByDesc('published_at')->limit(3)->get();

        return $summary;
    }

    /**
     * CSV of a list (the rows the account may see, in the list's order).
     *
     * @return list<list<string>>
     */
    public function csvRows(Partner $partner, string $list, bool $billing): array
    {
        return match ($list) {
            'delivery-notes' => $this->deliveryNotesCsv($partner),
            'invoices' => $billing ? $this->invoicesCsv($partner) : [],
            'purchases' => $this->purchasesCsv($partner),
            'payments' => $billing ? $this->paymentsCsv($partner) : [],
            default => [],
        };
    }

    // ---- queries --------------------------------------------------------------------------------------------------

    /** @return Builder<Order> 受注 of the 取引先: only the columns a customer may see */
    private function ordersQuery(Partner $partner): Builder
    {
        return Order::query()
            ->where('customer_id', $partner->id)
            ->select(['id', 'order_number', 'status', 'customer_id', 'product_name', 'quantity', 'unit', 'order_date', 'due_date', 'due_time',
                'manufactured_quantity', 'sold_quantity', 'sales_remaining', 'size_no', 'envelope_shape', 'updated_at']);
    }

    /** @return Builder<DeliveryNote> published 納品書 of the 取引先 (PP-02) */
    private function deliveryNotesQuery(Partner $partner): Builder
    {
        return DeliveryNote::query()->where('customer_id', $partner->id)->whereIn('send_status', DocumentPublication::PUBLISHED);
    }

    /** @return Builder<Invoice> published 請求書 of the 取引先 (PP-02) */
    private function invoicesQuery(Partner $partner): Builder
    {
        return Invoice::query()->where('customer_id', $partner->id)->whereIn('send_status', DocumentPublication::PUBLISHED);
    }

    /**
     * "2026-11" → [first day, last day]; null when blank or not a month.
     *
     * @return array{0: string, 1: string}|null
     */
    private function monthRange(?string $month): ?array
    {
        if ($month === null || preg_match('/^(\d{4})-(\d{2})$/', $month, $match) !== 1 || (int) $match[2] < 1 || (int) $match[2] > 12) {
            return null;
        }
        $start = new DateTimeImmutable($month.'-01');

        return [$start->format('Y-m-d'), $start->modify('last day of this month')->format('Y-m-d')];
    }

    /** @return list<list<string>> */
    private function deliveryNotesCsv(Partner $partner): array
    {
        $rows = [['納品書番号', '納品日', '注番', '品名', '摘要', '数量', '単位', '単価', '金額', '税率']];
        $notes = $this->deliveryNotesQuery($partner)->with('lines')->orderByDesc('sold_on')->orderByDesc('id')->limit(2000)->get();
        foreach ($notes as $note) {
            foreach ($note->lines as $line) {
                $rows[] = [$note->number, $note->sold_on?->format('Y/m/d') ?? '', (string) $line->getAttribute('order_number'), (string) $line->getAttribute('product_name'),
                    (string) $line->getAttribute('summary'), self::number($line->getAttribute('quantity')), (string) $line->getAttribute('unit'),
                    self::number($line->getAttribute('unit_price')), (string) (int) $line->getAttribute('amount'), (string) $line->getAttribute('tax_rate')];
            }
        }

        return $rows;
    }

    /** @return list<list<string>> */
    private function invoicesCsv(Partner $partner): array
    {
        $rows = [['請求書番号', '請求日', '締日', '前回御請求額', 'ご入金額', '繰越金額', '今回御買上額(税抜)', '消費税', '今回御請求額', '支払期限', '入金済', '入金状況']];
        $invoices = $this->invoicesQuery($partner)->with('receipt:id,invoice_id,billed_amount,settled_amount')->orderByDesc('invoiced_on')->orderByDesc('id')->limit(2000)->get();
        foreach ($invoices as $invoice) {
            $payment = $this->payment($partner, $invoice);
            $rows[] = [$invoice->number, $invoice->invoiced_on?->format('Y/m/d') ?? '', (string) $invoice->closing_day, (string) $invoice->previous_amount,
                (string) $invoice->received_amount, (string) $invoice->carried_amount, (string) $invoice->subtotal, (string) $invoice->tax_total,
                (string) $invoice->billed_total, $payment['due']?->format('Y/m/d') ?? '', (string) $payment['settled'], $payment['state']->label()];
        }

        return $rows;
    }

    /** @return list<list<string>> */
    private function purchasesCsv(Partner $partner): array
    {
        $rows = [['納品(仕入)No', '納品日', '注番', '品名', '数量', '単価', '金額', '断裁', '版代', '置き版代', '特色', '仕入金額合計']];
        $purchases = Purchase::query()->where('supplier_id', $partner->id)->with('order:id,order_number')->orderByDesc('purchased_on')->orderByDesc('id')->limit(5000)->get();
        foreach ($purchases as $purchase) {
            $rows[] = [(string) $purchase->purchase_number, $purchase->purchased_on->format('Y/m/d'), (string) $purchase->order?->order_number, (string) $purchase->product_name,
                self::number($purchase->quantity), self::number($purchase->unit_price), (string) $purchase->amount, (string) $purchase->cutting_amount,
                (string) $purchase->plate_amount, (string) $purchase->stored_plate_amount, (string) $purchase->spot_color_amount, (string) $purchase->total];
        }

        return $rows;
    }

    /** @return list<list<string>> */
    private function paymentsCsv(Partner $partner): array
    {
        $rows = [['支払日', '金種', '支払額', '備考']];
        $lines = PaymentLine::query()->where('supplier_id', $partner->id)->with('payment:id,paid_on')->orderByDesc('withdrawn_on')->orderByDesc('id')->limit(5000)->get();
        foreach ($lines as $line) {
            $rows[] = [($line->withdrawn_on ?? $line->payment->paid_on)->format('Y/m/d'), $line->method, (string) $line->amount, (string) $line->notes];
        }

        return $rows;
    }

    /** A decimal without trailing zeros ("1000.0000" → "1000"). */
    public static function number(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $text = (string) $value;

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
