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
use Modules\Core\Application\Cache\DataCache;
use Modules\Core\Application\Files\Uploads;
use Modules\Core\Application\Notifications\Notice;
use Modules\Core\Application\Notifications\Notifier;
use Modules\PartnerPortal\Domain\PartnerNotificationKind;
use Modules\PartnerPortal\Models\PartnerAccount;
use Modules\PartnerPortal\Models\PartnerMessage;
use Modules\PartnerPortal\Models\PartnerThread;

/**
 * The message chat of the 取引先ポータル (user, 2026-12-08; rule PP-05): each 取引先 has ONE chat with the company — its
 * people write there, to one of the 取引先's 自社担当者 or to all of them (user 2026-12-15, PartnerStaff), and ANY
 * administrator of the company or a 担当者 of that 取引先 answers (a shared inbox: 返信待ち until someone replies).
 * The 担当者 written to (all of them when no one is chosen) get the 通知 `partner-portal.message.staff`; the
 * administrators keep theirs.
 * A message is text and / or one file (partner-portal.attachments). Both sides are told: administrators by a Core 通知
 * (bell, e-mail per their 通知設定), the 取引先's people by a portal 通知 — once until they read the chat, not per message.
 */
final class PartnerMessaging
{
    public const NOTIFICATION = 'partner-portal.message';

    /** The 通知 of the 担当者 a 取引先 wrote to (user 2026-12-15). */
    public const STAFF_NOTIFICATION = 'partner-portal.message.staff';

    public const BODY_MAX = 5000;

    private const AWAITING = 'partner-portal:awaiting';

    /** The awaiting count is kept at most this long; a new message forgets it at once. */
    private const AWAITING_SECONDS = 3600;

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
            ->with(['account:id,name', 'user:id,name', 'recipient:id,name'])
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return $messages->reverse()->values();
    }

    /** @param  int|null  $to  the 担当者 written to (one of PartnerStaff::forPartner()); null: all of them */
    public function sendFromPartner(PartnerAccount $account, ?string $body, ?UploadedFile $file, ?int $to = null): PartnerMessage
    {
        [$body, $file] = $this->validate($body, $file);
        $staff = PartnerStaff::forPartner($account->partner_id);
        $recipient = $to === null ? null : $staff->firstWhere('id', $to);
        if ($to !== null && $recipient === null) {
            throw ValidationException::withMessages(['to' => '宛先の担当者を選び直してください。']);
        }
        $thread = $this->threadFor($account->partner_id);

        $message = DB::transaction(function () use ($thread, $account, $body, $file, $staff, $recipient): PartnerMessage {
            $message = $this->store($thread, $body, $file, ['partner_account_id' => $account->id, 'to_user_id' => $recipient?->id]);
            $before = $thread->staff_read_at;
            $thread->fill(['last_message_at' => $message->created_at, 'last_sender' => PartnerThread::FROM_PARTNER, 'partner_read_at' => $message->created_at])->save();

            $partner = $account->partner;
            $notice = fn (string $kind): Notice => Notice::make($kind)
                ->title($partner->name.' から新しいメッセージ'.($recipient !== null ? '（'.$recipient->name.' 宛）' : ''))
                ->body($account->name.': '.self::snippet($message))
                ->url(self::staffUrl($thread->id))
                ->openLabel('メッセージを開く')
                // once until someone of the company reads the chat
                ->once('partner-message:'.$thread->id.':'.($before->timestamp ?? 0));

            // the 担当者 written to (all of them when no one was chosen), then the administrators who were not among them
            $told = $this->notifier->send($notice(self::STAFF_NOTIFICATION), $recipient !== null ? [$recipient] : $staff);
            $toldIds = array_map(fn (User $user): int => $user->id, $told);
            $this->notifier->send(
                $notice(self::NOTIFICATION),
                $this->notifier->administrators()->reject(fn (User $user): bool => in_array($user->id, $toldIds, true)),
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
        self::authorizeStaff($user, $thread);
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

    /**
     * Where the unread part of a chat begins for one side (user 2026-12-15, as in a messenger: the chat shows
     * 「ここから未読」 and marks the messages after it): the first message of the other side after this side's last read.
     * Asked before the chat is marked read; a query only while it is unread.
     *
     * @param  bool  $forStaff  true: the company's side (unread = the 取引先's messages), false: the 取引先's
     */
    public static function firstUnreadId(PartnerThread $thread, bool $forStaff): ?int
    {
        if (! ($forStaff ? $thread->isUnreadByStaff() : $thread->isUnreadByPartner())) {
            return null;
        }
        $readAt = $forStaff ? $thread->staff_read_at : $thread->partner_read_at;
        $id = PartnerMessage::query()
            ->where('partner_thread_id', $thread->id)
            ->when(
                $forStaff,
                fn ($query) => $query->whereNotNull('partner_account_id')->whereNull('user_id'),
                fn ($query) => $query->whereNull('partner_account_id'),
            )
            ->when($readAt !== null, fn ($query) => $query->where('created_at', '>', $readAt))
            ->min('id');

        return $id === null ? null : (int) $id;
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
        self::authorizeStaff($user, $thread);
        $thread->forceFill(['last_sender' => PartnerThread::FROM_STAFF, 'staff_read_at' => now()])->save();
        $this->refreshAwaiting();
        PortalPulse::touchStaff();
    }

    /** 返信待ち: chats whose last message is the 取引先's — the badge of the staff page, one cache read. */
    public static function awaitingCount(): int
    {
        return (int) Cache::remember(self::AWAITING, self::AWAITING_SECONDS, fn (): int => PartnerThread::query()->where('last_sender', PartnerThread::FROM_PARTNER)->count());
    }

    /**
     * 返信待ち for a user: every chat for administrators, the chats of their own 取引先 for a 担当者 (user 2026-12-15) —
     * one cache read while no chat changed (the staff pulse is in the key).
     */
    public static function awaitingFor(User $user): int
    {
        if (self::staffMayRead($user)) {
            return self::awaitingCount();
        }

        return (int) DataCache::remember(
            'partner-portal:awaiting:'.$user->id.':'.PortalPulse::staffVersion(),
            fn (): int => PartnerThread::query()
                ->where('last_sender', PartnerThread::FROM_PARTNER)
                ->whereIn('partner_id', PartnerStaff::partnerIdsOf($user))
                ->count(),
        );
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

    /** Administrators: every chat, and the rest of the staff page (アカウント, お知らせ, アクセス履歴). */
    public static function staffMayRead(mixed $user): bool
    {
        return $user instanceof User && $user->user_type->isAdministrator();
    }

    /** May the user read and answer this 取引先's chat? Administrators, and the 取引先's 担当者 (user 2026-12-15). */
    public static function staffMayAnswer(mixed $user, int $partnerId): bool
    {
        return $user instanceof User && (self::staffMayRead($user) || PartnerStaff::isAssigned($user, $partnerId));
    }

    /** Does the user answer any chat — 取引先メッセージ in the メッセージ menu, the page's メッセージ tab? */
    public static function staffMayUseInbox(mixed $user): bool
    {
        return $user instanceof User && (self::staffMayRead($user) || PartnerStaff::answersAny($user));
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

    /** @param  array<string, int|null>  $author */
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

    private static function authorizeStaff(User $user, PartnerThread $thread): void
    {
        if (! self::staffMayAnswer($user, $thread->partner_id)) {
            throw ValidationException::withMessages(['body' => '管理者とこの取引先の担当者のみが返信できます。']);
        }
    }
}
