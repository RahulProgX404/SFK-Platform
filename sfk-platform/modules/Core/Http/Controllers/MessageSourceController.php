<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Core\Application\Notifications\MessageSources;

/** The counts of the メッセージ menu's other sources (MessageSources), asked again when one of their pulses moved. */
final class MessageSourceController
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json(MessageSources::counts($request->user()));
    }
}
