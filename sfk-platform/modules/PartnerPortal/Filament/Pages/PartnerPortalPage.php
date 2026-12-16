<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Filament\Pages;

use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Modules\Core\Filament\Support\Done;
use Modules\Core\Filament\Support\RichEditorTools;
use Modules\MasterData\Filament\Resources\Partners\PartnerResource;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Application\NoticePublisher;
use Modules\PartnerPortal\Application\PartnerAccounts;
use Modules\PartnerPortal\Application\PartnerMessaging;
use Modules\PartnerPortal\Application\PartnerStaff;
use Modules\PartnerPortal\Application\PortalPulse;
use Modules\PartnerPortal\Domain\NoticeAudience;
use Modules\PartnerPortal\Filament\PartnerAccountsTab;
use Modules\PartnerPortal\Http\Controllers\PortalMessageController;
use Modules\PartnerPortal\Models\PartnerAccessLog;
use Modules\PartnerPortal\Models\PartnerAccount;
use Modules\PartnerPortal\Models\PartnerMessage;
use Modules\PartnerPortal\Models\PartnerNotice;
use Modules\PartnerPortal\Models\PartnerThread;
use UnitEnum;

/**
 * 取引先ポータル for the company's administrators (user, 2026-12-08; docs/partner-portal.md):
 * - メッセージ: the chats of the 取引先 — one per 取引先 (PP-05), 返信待ち first; any administrator answers, with a file;
 *   対応済にする without a reply. Live by polling the staff pulse (one cache read, PortalPulse).
 * - アカウント: every account of /partner with its state (利用中 / 初回ログイン待ち / ロック中 / 停止中); each is managed
 *   on its 取引先's page (01. 取引先マスタ → 取引先ポータル, PartnerAccountsTab; user 2026-12-09), which a row opens.
 * - お知らせ: notices for 全取引先 / 得意先 / 仕入先 / one 取引先, with 重要 and 掲載期間 (PP-06); a 通知 at 掲載開始.
 * - アクセス履歴: sign-ins and downloads (PP-08).
 *
 * The 自社担当者 of a 取引先 (user 2026-12-15) open the page too, from 取引先メッセージ of the メッセージ menu or a 通知:
 * only メッセージ, with the chats of their own 取引先 — every other tab and action is for administrators.
 */
final class PartnerPortalPage extends Page
{
    use WithFileUploads;

    public const TITLE = '取引先ポータル';

    protected static ?string $title = self::TITLE;

    protected static ?string $navigationLabel = self::TITLE;

    protected static ?string $slug = 'partner-portal';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'システム';

    protected string $view = 'partner-portal::staff.page';

    #[Url]
    public string $tab = 'messages';

    #[Url]
    public ?int $thread = null;

    public string $threadSearch = '';

    public string $accountSearch = '';

    public string $reply = '';

    /** @var TemporaryUploadedFile|null */
    public $replyFile = null;

    /**
     * The first of the open chat's messages the company had not read when it opened (or that came in while it was open):
     * 「ここから未読」 and the marks of a messenger (user 2026-12-15); kept until another chat opens.
     */
    public ?int $unreadFrom = null;

    /** The staff pulse this page was drawn at (the poll redraws only when it moved). */
    public string $pulse = '';

    public static function canAccess(): bool
    {
        return PartnerMessaging::staffMayUseInbox(auth()->user());
    }

    /** システム → 取引先ポータル: administrators; 担当者 come through the メッセージ menu. */
    public static function shouldRegisterNavigation(): bool
    {
        return PartnerMessaging::staffMayRead(auth()->user());
    }

    public static function getNavigationBadge(): ?string
    {
        $count = PartnerMessaging::awaitingCount();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return '返信待ち';
    }

    public function mount(): void
    {
        $this->setTab($this->tab);
        $this->pulse = PortalPulse::staffVersion();
        $this->openThread($this->thread);
    }

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, $this->tabs(), true) ? $tab : 'messages';
    }

    /** The tab set from the browser (?tab=, a property update) is checked like setTab(). */
    public function updatedTab(): void
    {
        $this->setTab($this->tab);
    }

    /** @return list<string> the tabs the viewer opens: a 担当者 only メッセージ */
    public function tabs(): array
    {
        return $this->isAdministrator() ? ['messages', 'accounts', 'notices', 'activity'] : ['messages'];
    }

    public function isAdministrator(): bool
    {
        return PartnerMessaging::staffMayRead(auth()->user());
    }

    /** 返信待ち of the chats the viewer answers. */
    public function awaiting(): int
    {
        return PartnerMessaging::awaitingFor($this->viewer());
    }

    /** wire:poll: redraws only when a 取引先 wrote, read or was answered (one cache read otherwise). */
    public function checkPulse(): void
    {
        $version = PortalPulse::staffVersion();
        if ($version === $this->pulse) {
            $this->skipRender();

            return;
        }
        $this->pulse = $version;
        if ($this->tab === 'messages' && $this->thread !== null) {
            $open = $this->openRecord();
            if ($open !== null) {
                $this->unreadFrom ??= PartnerMessaging::firstUnreadId($open, forStaff: true);
                app(PartnerMessaging::class)->markReadByStaff($open);
                $this->pulse = PortalPulse::staffVersion();
            }
        }
    }

    public function openThread(?int $threadId): void
    {
        $this->thread = null;
        $this->unreadFrom = null;
        $this->reply = '';
        $this->replyFile = null;
        $this->resetErrorBag();
        if ($threadId === null) {
            return;
        }
        $record = PartnerThread::query()->find($threadId);
        // a chat of a 取引先 the viewer is not 担当 of stays closed (administrators open all)
        if ($record === null || ! PartnerMessaging::staffMayAnswer($this->viewer(), $record->partner_id)) {
            return;
        }
        $this->thread = $record->id;
        $this->unreadFrom = PartnerMessaging::firstUnreadId($record, forStaff: true);
        app(PartnerMessaging::class)->markReadByStaff($record);
        $this->pulse = PortalPulse::staffVersion();
    }

    /** A chat with a 取引先 that has none yet (from アカウント: メッセージ). */
    public function startThread(int $partnerId): void
    {
        abort_unless(PartnerMessaging::staffMayAnswer($this->viewer(), $partnerId), 403);
        $thread = app(PartnerMessaging::class)->threadFor($partnerId);
        $this->tab = 'messages';
        $this->openThread($thread->id);
    }

    public function sendReply(): void
    {
        $thread = $this->openRecord();
        if ($thread === null) {
            return;
        }
        $file = $this->replyFile instanceof TemporaryUploadedFile ? $this->replyFile : null;

        try {
            app(PartnerMessaging::class)->sendFromStaff($this->viewer(), $thread, $this->reply, $file);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $this->addError($key === 'file' ? 'replyFile' : 'reply', $messages[0]);
            }

            return;
        }

        $this->reply = '';
        $this->replyFile = null;
        $this->resetErrorBag();
        $this->pulse = PortalPulse::staffVersion();
        $this->dispatch('partner-chat-sent');
    }

    public function markHandled(): void
    {
        $thread = $this->openRecord();
        if ($thread !== null) {
            app(PartnerMessaging::class)->markHandled($this->viewer(), $thread);
            $this->pulse = PortalPulse::staffVersion();
            Done::make('対応済にしました', '取引先から新しいメッセージが届くと、また未対応に戻ります。')->send();
        }
    }

    public function removeReplyFile(): void
    {
        $this->replyFile = null;
    }

    // ---- アカウント ---------------------------------------------------------------------------------------------------

    /** The 取引先's page with its tab 取引先ポータル, where the account is managed. */
    public function partnerPageUrl(int $partnerId): string
    {
        return PartnerResource::getUrl('view', ['record' => $partnerId, 'tab' => PartnerAccountsTab::KEY]);
    }

    // ---- お知らせ ----------------------------------------------------------------------------------------------------

    public function createNoticeAction(): Action
    {
        return Action::make('createNotice')
            ->visible(fn (): bool => $this->isAdministrator())
            ->label('お知らせを追加')
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading('お知らせを追加')
            ->modalWidth(Width::FiveExtraLarge)
            ->modalSubmitActionLabel('保存')
            ->modalCancelActionLabel('キャンセル')
            ->schema(fn (): array => $this->noticeForm())
            ->fillForm(fn (): array => ['audience' => NoticeAudience::All->value, 'published_at' => now()->startOfMinute()])
            ->action(function (array $data): void {
                $notice = new PartnerNotice;
                $this->saveNotice($notice, $data);
                Done::make('保存しました', '保存が完了しました。')->send();
            });
    }

    public function editNoticeAction(): Action
    {
        return Action::make('editNotice')
            ->visible(fn (): bool => $this->isAdministrator())
            ->label('編集')
            ->iconButton()
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->modalHeading('お知らせを編集')
            ->modalWidth(Width::FiveExtraLarge)
            ->modalSubmitActionLabel('保存')
            ->modalCancelActionLabel('キャンセル')
            ->schema(fn (): array => $this->noticeForm())
            ->fillForm(function (array $arguments): array {
                $notice = $this->notice($arguments);

                return [...$notice->only(['title', 'body', 'partner_id', 'is_important', 'published_at', 'expires_at']), 'audience' => $notice->audience->value];
            })
            ->action(function (array $data, array $arguments): void {
                $this->saveNotice($this->notice($arguments), $data);
                Done::make('保存しました', '保存が完了しました。')->send();
            });
    }

    public function deleteNoticeAction(): Action
    {
        return Action::make('deleteNotice')
            ->visible(fn (): bool => $this->isAdministrator())
            ->label('削除')
            ->iconButton()
            ->icon(Heroicon::OutlinedTrash)
            ->color('gray')
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalIconColor('danger')
            ->modalHeading('このお知らせを削除しますか？')
            ->modalSubmitActionLabel('削除する')
            ->modalSubmitAction(fn (Action $action): Action => $action->color('danger'))
            ->modalCancelActionLabel('キャンセル')
            ->action(function (array $arguments): void {
                $this->notice($arguments)->delete();
                Done::make('削除しました', '削除が完了しました。')->send();
            });
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        // drawn only as a tab the viewer may open (the view branches on it too)
        $this->setTab($this->tab);

        return match ($this->tab) {
            'accounts' => ['accounts' => $this->accounts()],
            'notices' => ['notices' => PartnerNotice::query()->with('partner:id,name')->orderByDesc('published_at')->limit(200)->get()],
            'activity' => ['logs' => PartnerAccessLog::query()->with(['account:id,name', 'partner:id,name'])->latest('id')->limit(200)->get()],
            default => $this->messagesData(),
        };
    }

    /** @return array<string, mixed> */
    private function messagesData(): array
    {
        $search = trim($this->threadSearch);
        $threads = PartnerThread::query()
            ->with('partner:id,name')
            ->whereNotNull('last_message_at')
            // a 担当者: the chats of their own 取引先
            ->when(! $this->isAdministrator(), fn ($query) => $query->whereIn('partner_id', PartnerStaff::partnerIdsOf($this->viewer())))
            ->when($search !== '', fn ($query) => $query->whereHas('partner', fn ($q) => $q->where('name', 'like', '%'.$search.'%')))
            // 返信待ち first, then the latest
            ->orderByRaw('CASE WHEN last_sender = ? THEN 0 ELSE 1 END', [PartnerThread::FROM_PARTNER])
            ->orderByDesc('last_message_at')
            ->limit(200)
            ->get();

        $open = $this->openRecord();
        $messages = $open === null ? collect() : app(PartnerMessaging::class)->messages($open, null, 200);
        // the last message of each chat, for its line in the list (one query)
        $last = $threads->isEmpty() ? collect() : PartnerMessage::query()
            ->whereIn('id', PartnerMessage::query()->selectRaw('max(id)')->whereIn('partner_thread_id', $threads->pluck('id'))->groupBy('partner_thread_id'))
            ->get(['id', 'partner_thread_id', 'body', 'attachment_name'])
            ->keyBy('partner_thread_id');

        return [
            'threads' => $threads,
            'lastMessages' => $last,
            'open' => $open,
            'openPartner' => $open?->partner,
            'messages' => $messages,
            'accountCount' => $open === null ? 0 : PartnerAccount::query()->where('partner_id', $open->partner_id)->count(),
            // the 取引先's 自社担当者, whom it writes to
            'openStaff' => $open === null ? collect() : PartnerStaff::forPartner($open->partner_id),
            'extensions' => PartnerMessaging::extensions(),
        ];
    }

    /** @return Collection<int, PartnerAccount> */
    private function accounts(): Collection
    {
        $search = trim($this->accountSearch);

        return PartnerAccount::query()
            ->with('partner:id,name,is_customer,is_supplier')
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('email', 'like', '%'.mb_strtolower($search).'%')
                ->orWhereHas('partner', fn ($p) => $p->where('name', 'like', '%'.$search.'%'))))
            ->orderBy('partner_id')
            ->orderBy('name')
            ->limit(500)
            ->get();
    }

    public function fileSize(?int $bytes): string
    {
        return PortalMessageController::size((int) $bytes);
    }

    /** @return list<mixed> */
    private function noticeForm(): array
    {
        return [
            TextInput::make('title')->label('タイトル')->required()->maxLength(120),
            RichEditor::make('body')
                ->label('本文')
                ->tools(RichEditorTools::tools())
                ->toolbarButtons([
                    ['bold', 'italic', 'underline', 'strike', RichEditorTools::TEXT_COLOR, 'highlight', 'link'],
                    ['h2', 'h3'],
                    ['bulletList', 'orderedList', 'blockquote', 'horizontalRule'],
                    RichEditorTools::TABLE_GROUP,
                    ['undo', 'redo'],
                ])
                ->floatingToolbars([]),
            RichEditorTools::palette(),
            Grid::make(2)->schema([
                Select::make('audience')
                    ->label('対象')
                    ->options(NoticeAudience::options())
                    ->required()
                    ->live(),
                Select::make('partner_id')
                    ->label('取引先')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => PartnerAccounts::partnerOptions($search))
                    ->getOptionLabelUsing(fn ($value): ?string => Partner::query()->whereKey($value)->value('name'))
                    ->required(fn (Get $get): bool => $get('audience') === NoticeAudience::Partner->value)
                    ->visible(fn (Get $get): bool => $get('audience') === NoticeAudience::Partner->value),
                DateTimePicker::make('published_at')->label('掲載開始')->seconds(false)->required(),
                DateTimePicker::make('expires_at')->label('掲載終了')->seconds(false)->after('published_at'),
            ]),
            Toggle::make('is_important')->label('重要'),
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function saveNotice(PartnerNotice $notice, array $data): void
    {
        abort_unless($this->isAdministrator(), 403);
        $audience = NoticeAudience::from((string) $data['audience']);
        $notice->fill([
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'audience' => $audience,
            'partner_id' => $audience === NoticeAudience::Partner ? $data['partner_id'] : null,
            'is_important' => (bool) ($data['is_important'] ?? false),
            'published_at' => $data['published_at'],
            'expires_at' => $data['expires_at'] ?? null,
        ]);
        if (! $notice->exists) {
            $notice->created_by = $this->viewer()->id;
        }
        $notice->updated_by = $this->viewer()->id;
        $notice->save();

        // 掲載開始 has come: tell the 取引先 now (later ones: partner-portal:notify)
        app(NoticePublisher::class)->publish($notice->refresh());
    }

    private function openRecord(): ?PartnerThread
    {
        $thread = $this->thread === null ? null : PartnerThread::query()->with('partner:id,name,is_customer,is_supplier')->find($this->thread);

        return $thread !== null && PartnerMessaging::staffMayAnswer($this->viewer(), $thread->partner_id) ? $thread : null;
    }

    /** @param  array<string, mixed>  $arguments */
    private function notice(array $arguments): PartnerNotice
    {
        abort_unless($this->isAdministrator(), 403);

        return PartnerNotice::query()->findOrFail((int) ($arguments['notice'] ?? 0));
    }

    private function viewer(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User && self::canAccess(), 403);

        return $user;
    }
}
