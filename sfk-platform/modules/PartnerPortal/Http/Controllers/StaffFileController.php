<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Http\Controllers;

use Illuminate\Http\Request;
use Modules\PartnerPortal\Application\PartnerMessaging;
use Modules\PartnerPortal\Models\PartnerMessage;
use Symfony\Component\HttpFoundation\Response;

/** A file of a 取引先's chat for the company: administrators and the 取引先's 担当者 (取引先ポータル → メッセージ). */
final class StaffFileController
{
    public function __invoke(Request $request, int $message): Response
    {
        $record = PartnerMessage::query()->with('thread:id,partner_id')->find($message);
        abort_unless($record !== null && $record->hasAttachment() && PartnerMessaging::staffMayAnswer($request->user(), $record->thread->partner_id), 404);

        return PortalMessageController::download($record);
    }
}
