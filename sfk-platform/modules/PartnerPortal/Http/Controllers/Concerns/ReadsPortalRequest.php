<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Models\PartnerAccount;

/**
 * The signed-in account and its 取引先 (set by AuthenticatePartner), and the sections it may open: 得意先 pages for
 * customers, 仕入先 pages for suppliers, 請求・支払 only with 請求・支払情報を表示 — anything else is 404 (never a hint
 * that it exists).
 */
trait ReadsPortalRequest
{
    protected function account(Request $request): PartnerAccount
    {
        $account = $request->attributes->get('partnerAccount');
        abort_unless($account instanceof PartnerAccount, 401);

        return $account;
    }

    protected function partner(Request $request): Partner
    {
        $partner = $request->attributes->get('partner');
        abort_unless($partner instanceof Partner, 401);

        return $partner;
    }

    protected function customer(Request $request, bool $billing = false): Partner
    {
        $partner = $this->partner($request);
        abort_unless($partner->is_customer && (! $billing || $this->account($request)->can_view_billing), 404);

        return $partner;
    }

    protected function supplier(Request $request, bool $billing = false): Partner
    {
        $partner = $this->partner($request);
        abort_unless($partner->is_supplier && (! $billing || $this->account($request)->can_view_billing), 404);

        return $partner;
    }

    protected static function search(Request $request): ?string
    {
        $search = trim((string) $request->query('q'));

        return $search === '' ? null : mb_substr($search, 0, 100);
    }

    protected static function month(Request $request): ?string
    {
        $month = (string) $request->query('month');

        return preg_match('/^\d{4}-\d{2}$/', $month) === 1 ? $month : null;
    }
}
