<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Http\Controllers;

use Illuminate\Http\Request;
use Modules\PartnerPortal\Application\PartnerMessaging;
use Modules\PartnerPortal\Models\PartnerMessage;
use Symfony\Component\HttpFoundation\Response;

/** A file of a 取引先's chat for the company's administrators (取引先ポータル → メッセージ). */
final class StaffFileController
{
    public function __invoke(Request $request, int $message): Response
    {
        abort_unless(PartnerMessaging::staffMayRead($request->user()), 404);
        $record = PartnerMessage::query()->findOrFail($message);
        abort_unless($record->hasAttachment(), 404);

        return PortalMessageController::download($record);
    }
}
