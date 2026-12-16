<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Http\Controllers;

use Closure;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Domain\Search\SearchCorrection;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Application\NoticeFeed;
use Modules\PartnerPortal\Application\PartnerMessaging;
use Modules\PartnerPortal\Application\PartnerNotifier;
use Modules\PartnerPortal\Application\PortalData;
use Modules\PartnerPortal\Application\PortalFeatures;
use Modules\PartnerPortal\Domain\OrderStage;
use Modules\PartnerPortal\Domain\PartnerNotificationKind;
use Modules\PartnerPortal\Http\Controllers\Concerns\ReadsPortalRequest;
use Modules\PartnerPortal\Models\PartnerNotice;
use Modules\PartnerPortal\Models\PartnerThread;

/**
 * The pages of the 取引先ポータル (docs/partner-portal.md): ホーム, 注文状況 (hidden for now, PP-13), 納品書, 請求書
 * (得意先), 納品実績, 入金状況 (仕入先), お知らせ — each read through PortalData (お知らせ: NoticeFeed), narrowed to the
 * signed-in 取引先.
 */
final class PortalPageController
{
    use ReadsPortalRequest;

    public function __construct(private readonly PortalData $data, private readonly NoticeFeed $notices) {}

    /**
     * ホーム (user 2026-12-11, PP-13): simple enough to read at a glance at any age — the greeting with the company's
     * name, the latest お知らせ (date + title, a link to each, 未読 ones highlighted) and a button per page, with the
     * number of new messages, 納品書 and 請求書 on it (user 2026-12-15). No other figures.
     */
    public function home(Request $request): View
    {
        $account = $this->account($request);
        $partner = $this->partner($request);

        return view('partner-portal::portal.home', [
            'notices' => $this->notices->latest($account, $partner, self::HOME_NOTICES),
            // the メッセージ button's count; the layout's tab reuses it (one query)
            'unreadMessages' => PartnerMessaging::unreadByPartner(PartnerThread::query()->firstWhere('partner_id', $partner->id)),
            // the 納品書 / 請求書 buttons' counts; the layout's bell reuses them (one query)
            'unreadByKind' => PartnerNotifier::unreadByKind($account),
        ]);
    }

    /** お知らせ on ホーム: the latest ones (user 2026-12-11). */
    public const HOME_NOTICES = 10;

    public function orders(Request $request): View
    {
        abort_unless(PortalFeatures::ordersShown(), 404);
        $partner = $this->customer($request);
        $filter = in_array($request->query('filter'), ['open', 'done', 'all'], true) ? (string) $request->query('filter') : 'open';

        [$orders, $search, $typedAs] = $this->corrected($request, $partner, 'orders', fn (?string $search) => $this->data->orders($partner, $filter, $search));

        return view('partner-portal::portal.orders', [
            'orders' => $orders,
            'filter' => $filter,
            'search' => $search,
            'typedAs' => $typedAs,
        ]);
    }

    public function order(Request $request, int $order): View
    {
        abort_unless(PortalFeatures::ordersShown(), 404);
        $partner = $this->customer($request);
        $record = $this->data->order($partner, $order);

        return view('partner-portal::portal.order', [
            'order' => $record,
            'stage' => OrderStage::of($record->status, $record->quantity === null ? null : (float) $record->quantity, (float) $record->getAttribute('sold_quantity')),
            'deliveries' => $this->data->orderDeliveries($partner, $record),
        ]);
    }

    public function deliveryNotes(Request $request): View
    {
        $partner = $this->customer($request);
        [$notes, $search, $typedAs] = $this->corrected($request, $partner, 'delivery-notes', fn (?string $search) => $this->data->deliveryNotes($partner, $search, self::month($request)));

        return view('partner-portal::portal.delivery-notes', [
            'notes' => $notes,
            'unread' => PartnerNotifier::unreadDocuments($this->account($request), PartnerNotificationKind::DeliveryNote, array_map(fn ($item): int => (int) $item->id, $notes->items())),
            'search' => $search,
            'typedAs' => $typedAs,
            'month' => self::month($request),
        ]);
    }

    public function deliveryNote(Request $request, int $note): View
    {
        $partner = $this->customer($request);
        $record = $this->data->deliveryNote($partner, $note);
        PartnerNotifier::markDocumentRead($this->account($request), PartnerNotificationKind::DeliveryNote, $record->id);

        return view('partner-portal::portal.delivery-note', ['note' => $record]);
    }

    public function invoices(Request $request): View
    {
        $partner = $this->customer($request, billing: true);
        $payments = PortalFeatures::invoicePaymentsShown();
        // the 未払い / 支払済 tabs go with the hidden payment columns
        $filter = $payments && in_array($request->query('filter'), ['outstanding', 'paid', 'all'], true) ? (string) $request->query('filter') : 'all';

        $invoices = $this->data->invoices($partner, $filter, self::month($request));

        return view('partner-portal::portal.invoices', [
            'payments' => $payments,
            'invoices' => $invoices,
            'unread' => PartnerNotifier::unreadDocuments($this->account($request), PartnerNotificationKind::Invoice, array_map(fn ($item): int => (int) $item->id, $invoices->items())),
            'filter' => $filter,
            'month' => self::month($request),
            'data' => $this->data,
            'partner' => $partner,
        ]);
    }

    public function invoice(Request $request, int $invoice): View
    {
        $partner = $this->customer($request, billing: true);
        $record = $this->data->invoice($partner, $invoice);
        PartnerNotifier::markDocumentRead($this->account($request), PartnerNotificationKind::Invoice, $record->id);

        return view('partner-portal::portal.invoice', [
            'invoice' => $record,
            'payment' => $this->data->payment($partner, $record),
        ]);
    }

    public function purchases(Request $request): View
    {
        $partner = $this->supplier($request);

        [$purchases, $search, $typedAs] = $this->corrected($request, $partner, 'purchases', fn (?string $search) => $this->data->purchases($partner, $search, self::month($request)));

        return view('partner-portal::portal.purchases', [
            'purchases' => $purchases,
            'search' => $search,
            'typedAs' => $typedAs,
            'month' => self::month($request),
        ]);
    }

    public function payments(Request $request): View
    {
        $partner = $this->supplier($request, billing: true);

        return view('partner-portal::portal.payments', [
            'payments' => $this->data->payments($partner),
            'months' => $this->data->payables($partner),
        ]);
    }

    /** お知らせ: 未読 ones marked until each is opened (user 2026-12-10). */
    public function notices(Request $request): View
    {
        return view('partner-portal::portal.notices', [
            'notices' => $this->notices->page($this->account($request), $this->partner($request)),
            'unread' => $this->notices->unreadCount($this->account($request), $this->partner($request)),
        ]);
    }

    public function readNotices(Request $request): RedirectResponse
    {
        $this->notices->markAllRead($this->account($request), $this->partner($request));

        return back()->with('status', 'すべてのお知らせを既読にしました。');
    }

    /** A notice of the portal; opening it marks it read. */
    public function notice(Request $request, int $notice): View
    {
        $partner = $this->partner($request);
        $record = PartnerNotice::query()->visibleTo($partner)->whereKey($notice)->firstOrFail();
        $this->notices->markRead($this->account($request), $record);

        return view('partner-portal::portal.notice', [
            'notice' => $record,
            'html' => filled($record->body) ? RichContentRenderer::make($record->body)->toHtml() : null,
        ]);
    }

    /** A notice of 共通管理 → お知らせ whose 公開先 is 取引先 or 全員 (user 2026-12-10); opening it marks it read. */
    public function companyNotice(Request $request, int $notice): View
    {
        $record = $this->notices->companyNotice($notice);
        $this->notices->markRead($this->account($request), $record);

        return view('partner-portal::portal.notice', [
            'notice' => $record,
            'html' => filled($record->body) ? RichContentRenderer::make($record->body)->toHtml() : null,
        ]);
    }

    /**
     * A search that found nothing is tried once more with its typo fixed (Core SearchCorrection, from the 取引先's own
     * numbers and 品名; user 2026-12-16) — unless ?exact=1 asks for the search as typed.
     *
     * @template T of LengthAwarePaginator
     *
     * @param  'orders'|'delivery-notes'|'purchases'  $list
     * @param  Closure(?string): T  $rows
     * @return array{0: T, 1: ?string, 2: ?string} the rows, the search shown, the search as typed when it was corrected
     */
    private function corrected(Request $request, Partner $partner, string $list, Closure $rows): array
    {
        $search = self::search($request);
        $result = $rows($search);
        if ($search === null || $result->total() > 0 || $request->boolean('exact')) {
            return [$result, $search, null];
        }
        $fixed = SearchCorrection::correct($search, $this->data->searchValues($partner, $list));
        if ($fixed === null) {
            return [$result, $search, null];
        }
        $again = $rows($fixed);

        return $again->total() > 0 ? [$again, $fixed, $search] : [$result, $search, null];
    }
}
