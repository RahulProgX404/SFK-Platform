<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Application\PartnerAccounts;

/**
 * 取引先ポータルのご案内 (PP-14): the letter with a 初回ログインコード an administrator just issued, to print and post.
 * The code is never stored readable: the issuing administrator's session keeps it for a few minutes for this page only.
 */
final class StaffSignupLetterController
{
    public const SESSION = 'partner-portal.signup-letter';

    public const MINUTES = 15;

    public function __invoke(Request $request, int $partner): View
    {
        $user = $request->user();
        abort_unless($user instanceof User && PartnerAccounts::mayManage($user), 403);

        $letter = $request->session()->get(self::SESSION);
        abort_unless(is_array($letter) && (int) ($letter['partner_id'] ?? 0) === $partner && (int) ($letter['until'] ?? 0) >= now()->timestamp, 404);

        return view('partner-portal::staff.letter', [
            'partner' => Partner::query()->findOrFail($partner),
            'code' => (string) $letter['code'],
            'expiresAt' => (string) $letter['expires_at'],
            'url' => route('partner.signup'),
            'company' => (string) config('partner-portal.company.name'),
        ]);
    }
}
