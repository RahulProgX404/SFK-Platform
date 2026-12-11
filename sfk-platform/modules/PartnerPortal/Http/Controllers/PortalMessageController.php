<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Modules\Core\Application\Files\Uploads;
use Modules\PartnerPortal\Application\PartnerMessaging;
use Modules\PartnerPortal\Http\Controllers\Concerns\ReadsPortalRequest;
use Modules\PartnerPortal\Models\PartnerMessage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * メッセージ of the 取引先ポータル (rule PP-05): the ONE chat of the 取引先 with the company. The page draws the latest
 * messages; while open it asks the pulse and fetches only the newer ones (feed). Opening it marks the company's
 * messages read for the whole 取引先.
 */
final class PortalMessageController
{
    use ReadsPortalRequest;

    public function __construct(private readonly PartnerMessaging $messaging) {}

    public function index(Request $request): View
    {
        $partner = $this->partner($request);
        $thread = $this->messaging->threadFor($partner->id);
        $this->messaging->markReadByPartner($thread);

        return view('partner-portal::portal.messages', [
            'thread' => $thread,
            'messages' => $this->present($this->messaging->messages($thread), $partner->name),
            'extensions' => PartnerMessaging::extensions(),
            'maxKb' => (int) config('partner-portal.attachments.max_kb'),
        ]);
    }

    public function feed(Request $request): JsonResponse
    {
        $partner = $this->partner($request);
        $thread = $this->messaging->threadFor($partner->id);
        $after = max(0, (int) $request->query('after'));
        $messages = $this->messaging->messages($thread, $after);
        if ($messages->isNotEmpty()) {
            $this->messaging->markReadByPartner($thread);
        }

        return response()->json([
            'messages' => $this->present($messages, $partner->name),
            // 既読: the company read up to here
            'staff_read_at' => $thread->staff_read_at?->toIso8601String(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $account = $this->account($request);
        $file = $request->file('file');
        $message = $this->messaging->sendFromPartner($account, (string) $request->input('body', ''), $file instanceof UploadedFile ? $file : null);

        if ($request->expectsJson()) {
            return response()->json(['messages' => $this->present(collect([$message->load(['user:id,name'])]), $this->partner($request)->name)]);
        }

        return redirect()->route('partner.messages');
    }

    public function file(Request $request, int $message): Response
    {
        $account = $this->account($request);
        $record = PartnerMessage::query()->with('thread')->findOrFail($message);
        abort_unless(PartnerMessaging::partnerMayRead($account, $record) && $record->hasAttachment(), 404);

        return self::download($record);
    }

    /**
     * @param  Collection<int, PartnerMessage>  $messages
     * @param  string  $partnerName  the signed-in 取引先: the author of its own messages
     * @return list<array<string, mixed>>
     */
    private function present(Collection $messages, string $partnerName): array
    {
        $company = (string) config('partner-portal.company.name');

        return $messages->map(fn (PartnerMessage $message): array => [
            'id' => $message->id,
            'mine' => ! $message->isFromStaff(),
            // the 取引先's own messages under its company name, never a person's (user 2026-12-11, PP-13)
            'author' => $message->isFromStaff() ? $company.($message->user !== null ? '　'.$message->user->name : '') : $partnerName,
            'body' => $message->body,
            'time' => $message->created_at->format('Y/m/d H:i'),
            'at' => $message->created_at->toIso8601String(),
            'file' => $message->hasAttachment() ? [
                'name' => $message->attachment_name,
                'size' => self::size((int) $message->attachment_size),
                'url' => route('partner.messages.file', $message->id),
                'image' => $message->isImage(),
            ] : null,
        ])->values()->all();
    }

    public static function size(int $bytes): string
    {
        return match (true) {
            $bytes >= 1048576 => number_format($bytes / 1048576, 1).' MB',
            $bytes >= 1024 => number_format($bytes / 1024).' KB',
            default => $bytes.' B',
        };
    }

    /** The file of a message, inline for images and PDFs, else as a download. */
    public static function download(PartnerMessage $message): Response
    {
        $disk = Uploads::storage();
        abort_unless($message->attachment_path !== null && $disk->exists($message->attachment_path), 404);
        $name = (string) $message->attachment_name;
        $fallback = (string) preg_replace('/[^\x20-\x7E]|[%\/\\\\"]/', '_', $name);
        $mime = (string) ($message->attachment_mime ?: 'application/octet-stream');
        $inline = $message->isImage() || $mime === 'application/pdf';

        return response((string) $disk->get($message->attachment_path), 200, [
            'Content-Type' => $inline ? $mime : 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition($inline ? 'inline' : 'attachment', $name, $fallback),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            // an uploaded file never runs anything in the site's origin
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
