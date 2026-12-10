<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Core\Application\Files\Uploads;
use Modules\Core\Application\Notifications\Notice;
use Modules\Core\Application\Notifications\Notifier;
use Modules\PartnerPortal\Domain\PartnerNotificationKind;
use Modules\PartnerPortal\Models\PartnerAccount;
use Modules\PartnerPortal\Models\PartnerMessage;
use Modules\PartnerPortal\Models\PartnerThread;

/**
 * The message chat of the 取引先ポータル (user, 2026-12-08; rule PP-05): each 取引先 has ONE chat with the company — its
 * people write there, and ANY administrator of the company answers (a shared inbox: 返信待ち until someone replies).
 * A message is text and / or one file (partner-portal.attachments). Both sides are told: administrators by a Core 通知
 * (bell, e-mail per their 通知設定), the 取引先's people by a portal 通知 — once until they read the chat, not per message.
 */
final class PartnerMessaging
{
    public const NOTIFICATION = 'partner-portal.message';

    public const BODY_MAX = 5000;

    private const AWAITING = 'partner-portal:awaiting';

    public function __construct(
        private readonly Notifier $notifier,
        private readonly PartnerNotifier $partners,
    ) {}

    public function threadFor(int $partnerId): PartnerThread
    {
        return PartnerThread::query()->firstOrCreate(['partner_id' => $partnerId]);
    }

    /**
     * The latest messages of a chat, oldest first; with $afterId only the newer ones.
     *
     * @return Collection<int, PartnerMessage>
     */
    public function messages(PartnerThread $thread, ?int $afterId = null, int $limit = 100): Collection
    {
        $messages = PartnerMessage::query()
            ->where('partner_thread_id', $thread->id)
            ->when($afterId !== null, fn ($query) => $query->where('id', '>', $afterId))
            ->with(['account:id,name', 'user:id,name'])
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return $messages->reverse()->values();
    }

    public function sendFromPartner(PartnerAccount $account, ?string $body, ?UploadedFile $file): PartnerMessage
    {
        [$body, $file] = $this->validate($body, $file);
        $thread = $this->threadFor($account->partner_id);

        $message = DB::transaction(function () use ($thread, $account, $body, $file): PartnerMessage {
            $message = $this->store($thread, $body, $file, ['partner_account_id' => $account->id]);
            $before = $thread->staff_read_at;
            $thread->fill(['last_message_at' => $message->created_at, 'last_sender' => PartnerThread::FROM_PARTNER, 'partner_read_at' => $message->created_at])->save();

            $partner = $account->partner;
            $this->notifier->send(
                Notice::make(self::NOTIFICATION)
                    ->title($partner->name.' から新しいメッセージ')
                    ->body($account->name.': '.self::snippet($message))
                    ->url(self::staffUrl($thread->id))
                    ->openLabel('メッセージを開く')
                    // once until an administrator reads the chat
                    ->once('partner-message:'.$thread->id.':'.($before->timestamp ?? 0)),
                $this->notifier->administrators(),
            );

            return $message;
        });

        $this->refreshAwaiting();
        PortalPulse::touch($account->partner_id);
        PortalPulse::touchStaff();

        return $message;
    }

    public function sendFromStaff(User $user, PartnerThread $thread, ?string $body, ?UploadedFile $file): PartnerMessage
    {
        self::authorizeStaff($user);
        [$body, $file] = $this->validate($body, $file);

        $message = DB::transaction(function () use ($thread, $user, $body, $file): PartnerMessage {
            $message = $this->store($thread, $body, $file, ['user_id' => $user->id]);
            $before = $thread->partner_read_at;
            $thread->fill(['last_message_at' => $message->created_at, 'last_sender' => PartnerThread::FROM_STAFF, 'staff_read_at' => $message->created_at])->save();

            $this->partners->send(
                $thread->partner_id,
                PartnerNotificationKind::Message,
                config('partner-portal.company.name').'からメッセージが届きました',
                self::snippet($message),
                route('partner.messages'),
                // once until someone of the 取引先 reads the chat
                'message:'.$thread->id.':'.($before->timestamp ?? 0),
            );

            return $message;
        });

        $this->refreshAwaiting();
        PortalPulse::touch($thread->partner_id);
        PortalPulse::touchStaff();

        return $message;
    }

    /**
     * The company's messages the 取引先 has not read yet (the メッセージ tab, user 2026-12-10): those after its last read —
     * no query while the chat is read.
     */
    public static function unreadByPartner(?PartnerThread $thread): int
    {
        if ($thread === null || ! $thread->isUnreadByPartner()) {
            return 0;
        }

        return max(1, PartnerMessage::query()
            ->where('partner_thread_id', $thread->id)
            ->whereNull('partner_account_id')
            ->when($thread->partner_read_at !== null, fn ($query) => $query->where('created_at', '>', $thread->partner_read_at))
            ->count());
    }

    public function markReadByPartner(PartnerThread $thread): void
    {
        if ($thread->isUnreadByPartner()) {
            $thread->forceFill(['partner_read_at' => now()])->save();
            PortalPulse::touchStaff();
        }
    }

    public function markReadByStaff(PartnerThread $thread): void
    {
        if ($thread->isUnreadByStaff()) {
            $thread->forceFill(['staff_read_at' => now()])->save();
            PortalPulse::touch($thread->partner_id);
            PortalPulse::touchStaff();
        }
    }

    /** 対応済にする: the chat needs no reply (e.g. a thank-you), without writing one. */
    public function markHandled(User $user, PartnerThread $thread): void
    {
        self::authorizeStaff($user);
        $thread->forceFill(['last_sender' => PartnerThread::FROM_STAFF, 'staff_read_at' => now()])->save();
        $this->refreshAwaiting();
        PortalPulse::touchStaff();
    }

    /** 返信待ち: chats whose last message is the 取引先's — the badge of the staff page, one cache read. */
    public static function awaitingCount(): int
    {
        return (int) Cache::remember(self::AWAITING, 3600, fn (): int => PartnerThread::query()->where('last_sender', PartnerThread::FROM_PARTNER)->count());
    }

    public function refreshAwaiting(): void
    {
        DB::afterCommit(fn () => Cache::forget(self::AWAITING));
    }

    /** May this account read the message's file? (own 取引先 only) */
    public static function partnerMayRead(PartnerAccount $account, PartnerMessage $message): bool
    {
        return $message->thread->partner_id === $account->partner_id;
    }

    public static function staffMayRead(?User $user): bool
    {
        return $user instanceof User && $user->user_type->isAdministrator();
    }

    public static function snippet(PartnerMessage $message): string
    {
        $text = trim((string) $message->body);
        if ($text === '') {
            return '📎 '.$message->attachment_name;
        }

        return Str::limit((string) preg_replace('/\s+/u', ' ', $text), 80);
    }

    public static function staffUrl(int $threadId): string
    {
        return route('filament.erp.pages.partner-portal', ['tab' => 'messages', 'thread' => $threadId]);
    }

    /** @return list<string> accepted file extensions */
    public static function extensions(): array
    {
        return array_values(array_map('strval', (array) config('partner-portal.attachments.extensions', [])));
    }

    /** @return array{0: string|null, 1: UploadedFile|null} */
    private function validate(?string $body, ?UploadedFile $file): array
    {
        $body = $body === null ? null : trim(str_replace(["\r\n", "\r"], "\n", $body));
        $body = $body === '' ? null : $body;

        Validator::make(['body' => $body, 'file' => $file], [
            'body' => ['nullable', 'string', 'max:'.self::BODY_MAX, 'required_without:file'],
            'file' => ['nullable', 'file', 'max:'.(int) config('partner-portal.attachments.max_kb', 20480), 'extensions:'.implode(',', self::extensions())],
        ], [
            'body.required_without' => 'メッセージを入力するか、ファイルを添付してください。',
        ], [
            'body' => 'メッセージ',
            'file' => '添付ファイル',
        ])->validate();

        return [$body, $file];
    }

    /** @param  array<string, int>  $author */
    private function store(PartnerThread $thread, ?string $body, ?UploadedFile $file, array $author): PartnerMessage
    {
        $data = ['partner_thread_id' => $thread->id, 'body' => $body, ...$author];
        if ($file !== null) {
            $path = $file->storeAs(
                'partner-portal/messages/'.$thread->partner_id,
                Str::uuid()->toString().'.'.strtolower($file->getClientOriginalExtension()),
                ['disk' => Uploads::disk()],
            );
            if ($path === false) {
                throw ValidationException::withMessages(['file' => 'ファイルを保存できませんでした。']);
            }
            $data += [
                'attachment_path' => $path,
                'attachment_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'attachment_size' => (int) $file->getSize(),
                'attachment_mime' => mb_substr((string) $file->getMimeType(), 0, 128),
            ];
        }

        return PartnerMessage::query()->create($data);
    }

    private static function authorizeStaff(User $user): void
    {
        if (! self::staffMayRead($user)) {
            throw ValidationException::withMessages(['body' => '管理者のみが返信できます。']);
        }
    }
}
