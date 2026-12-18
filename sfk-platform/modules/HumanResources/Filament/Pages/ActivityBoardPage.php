<?php

declare(strict_types=1);

namespace Modules\HumanResources\Filament\Pages;

use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;
use Modules\Core\Application\Failures\ActionNotAllowed;
use Modules\HumanResources\Application\ActivitySchedules\ActivityBoard;
use Modules\HumanResources\Domain\ActivitySchedules\OutingStatus;
use Modules\HumanResources\Domain\LeaveRequests\LeaveRequestStatus;
use Modules\HumanResources\Filament\Resources\LeaveRequests\LeaveRequestResource;
use Modules\HumanResources\Models\ActivityReturnWatch;
use Modules\HumanResources\Models\ActivitySchedule;
use Modules\HumanResources\Models\LeaveRequest;

/**
 * 行先掲示板 (user, 2026-12-03; redesigned 2026-12-04 as the office whiteboard): for every signed-in user, opened from
 * the sidebar's company-wide items (with 会社カレンダー and メッセージ) and the labelled button next to the bell on the
 * dashboard's home (HumanResourcesPlugin) — both with the number of people out now. On top: the user's own status with
 * their next step (外出を登録 / 帰社しました), then the whiteboard — a card per person (ActivityBoard::whiteboard(),
 * filtered by 外出中 / 在社 / すべて and a name in the browser — 外出中 first and chosen at first, user 2026-12-18), each card with
 * the buttons of its outing (no list of outings, user 2026-12-04). 外出予定 of one day (‹ 今日 ›, ?date=): who is out of the
 * company, why and when they come back (ActivityBoard), with 外出予定を追加 (always today) / 編集 / 帰社 / 削除 — after 帰社
 * only for administrators. Below it 休暇・勤怠予定 from 16. 申請管理: today, tomorrow and later (as far as the user may see
 * the requests, as the dashboard's card). While someone is out, every other user has 通知 on their row: pressed once, it
 * sends them a 通知 when that person comes back (帰社, user 2026-12-04). Live: redrawn when outings, requests or users change (DataPulse).
 */
final class ActivityBoardPage extends Page
{
    public const TITLE = '行先掲示板';

    /** 休暇・勤怠予定 after tomorrow: at most this many */
    public const LATER_ROWS = 100;

    protected static ?string $title = self::TITLE;

    protected static ?string $slug = 'schedule';

    /** with the company-wide items at the top of the sidebar: after 会社カレンダー (-100), before メッセージ (-90) */
    protected static ?int $navigationSort = -95;

    /** The board's own icon (hr::activity-board.icon): the sidebar, the top bar, the page. */
    public static function icon(): HtmlString
    {
        return new HtmlString(view('hr::activity-board.icon')->render());
    }

    public static function getNavigationIcon(): Htmlable
    {
        return self::icon();
    }

    /** The people out now (外出中 / 戻り予定超過), on the sidebar item; nothing when no one is out. */
    public static function getNavigationBadge(): ?string
    {
        $out = app(ActivityBoard::class)->outNow();

        return $out > 0 ? (string) $out : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'info';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return '外出中';
    }

    protected string $view = 'hr::activity-board.page';

    #[Url(as: 'date')]
    public string $day = '';

    /** @var list<int>|null outings the user may change, known once the board is drawn (no query per row) */
    private ?array $changeableIds = null;

    /** @var array<int, bool>|null outings with the user's 帰社 button => greyed out (帰社済, or before the 外出 time) */
    private ?array $returnIds = null;

    /** @var array<int, bool>|null outings with the user's 通知 button => greyed out (pressed already) */
    private ?array $watchIds = null;

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User;
    }

    /**
     * Live: what the page reads.
     *
     * @return list<string>
     */
    public static function liveTables(): array
    {
        return [(new ActivitySchedule)->getTable(), (new LeaveRequest)->getTable(), (new User)->getTable()];
    }

    public function mount(): void
    {
        $this->day = $this->date()->format('Y-m-d');
    }

    public function getHeader(): View
    {
        return view('core::filament.company-calendar-header', [
            'title' => self::TITLE,
            'homeUrl' => Filament::getCurrentOrDefaultPanel()->getUrl(),
        ]);
    }

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    /** @return array<string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'sfk-app-page', 'sfk-board-page'];
    }

    public function shiftDay(int $days): void
    {
        $this->day = $this->date()->addDays(max(-366, min(366, $days)))->format('Y-m-d');
    }

    public function showToday(): void
    {
        $this->day = CarbonImmutable::today()->format('Y-m-d');
    }

    /** The day shown: ?date= when it is a date, else today. */
    public function date(): CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->day) === 1) {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $this->day);
            if ($date !== null && $date->format('Y-m-d') === $this->day) {
                return $date;
            }
        }

        return CarbonImmutable::today();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $date = $this->date();
        $today = CarbonImmutable::today();
        $board = app(ActivityBoard::class);
        $outings = $board->day($date, $this->viewer());
        $cards = $board->whiteboard($date, $this->viewer(), $outings, $today);
        $counts = ['all' => count($cards), 'in' => 0, 'out' => 0];
        foreach ($cards as $card) {
            $group = $card['presence']->group();
            if (isset($counts[$group])) {
                $counts[$group]++;
            }
        }
        $this->changeableIds = array_values(array_map(fn (array $outing): int => $outing['id'], array_filter($outings, fn (array $outing): bool => $outing['can_change'])));
        $this->returnIds = [];
        $this->watchIds = [];
        foreach ($outings as $outing) {
            if ($outing['can_return']) {
                $this->returnIds[$outing['id']] = $outing['returned'] !== null || $outing['status'] === OutingStatus::Planned;
            }
            if ($outing['can_watch']) {
                $this->watchIds[$outing['id']] = $outing['watching'];
            }
        }

        return [
            'refreshIn' => $this->nextDeparture($outings),
            'date' => $date,
            'today' => $today,
            'isToday' => $date->isSameDay($today),
            'outings' => $outings,
            'cards' => $cards,
            'me' => ($cards[0]['is_me'] ?? false) ? $cards[0] : null,
            'counts' => $counts,
            'absences' => $this->absences($today),
            'requestsUrl' => LeaveRequestResource::canViewAny() ? LeaveRequestResource::getUrl() : null,
            'liveTables' => self::liveTables(),
        ];
    }

    /**
     * Milliseconds until the next 外出 time of an outing whose 帰社 button waits for it (the board redraws then, so the
     * button turns on by itself), or null.
     *
     * @param  list<array{leaves: string, departs: string|null, status: OutingStatus, can_return: bool}>  $outings
     */
    private function nextDeparture(array $outings): ?int
    {
        $now = CarbonImmutable::now();
        $next = null;
        foreach ($outings as $outing) {
            if ($outing['can_return'] && $outing['status'] === OutingStatus::Planned && $outing['departs'] !== null && $outing['leaves'] === $now->format('Y-m-d')) {
                $at = CarbonImmutable::parse($outing['leaves'].' '.$outing['departs']);
                $next = $next === null || $at->lt($next) ? $at : $next;
            }
        }

        // a second into that minute, at most a day ahead
        return $next === null ? null : (int) min(86_400_000, max(1000, $now->diffInMilliseconds($next, absolute: false) + 1000));
    }

    /**
     * 休暇・勤怠予定 from today on — 今日, 明日 and 今後 (later, at most LATER_ROWS): 16. 申請管理 (申請中 and 承認済) the user
     * may see; one query.
     *
     * @return array{today: list<array<string, mixed>>, tomorrow: list<array<string, mixed>>, later: list<array<string, mixed>>}
     */
    private function absences(CarbonImmutable $today): array
    {
        $groups = ['today' => [], 'tomorrow' => [], 'later' => []];
        if (! LeaveRequestResource::canViewAny()) {
            return $groups;
        }

        $tomorrow = $today->addDay()->format('Y-m-d');
        $requests = LeaveRequestResource::onlyVisible(LeaveRequest::query())
            ->with(['applicant:id,name', 'worker:id,name'])
            ->whereDate('target_on', '>=', $today->format('Y-m-d'))
            ->where('status', '!=', LeaveRequestStatus::Draft->value)
            ->orderBy('target_on')->orderBy('id')
            ->limit(self::LATER_ROWS + 200)
            ->get();

        foreach ($requests as $request) {
            $day = $request->target_on->format('Y-m-d');
            $group = $day === $today->format('Y-m-d') ? 'today' : ($day === $tomorrow ? 'tomorrow' : 'later');
            if ($group === 'later' && count($groups['later']) >= self::LATER_ROWS) {
                break;
            }
            $groups[$group][] = [
                'date' => $request->target_on,
                'name' => (string) ($request->worker ?? $request->applicant)->name,
                'type' => $request->request_type,
                'category' => $request->category,
                'time' => $request->clock_time ?? $request->total_time,
                'approved' => $request->status === LeaveRequestStatus::Approved,
                'url' => LeaveRequestResource::getUrl('view', ['record' => $request]),
            ];
        }

        return $groups;
    }

    public function addAction(): Action
    {
        return Action::make('add')
            ->label('外出を登録')
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading('外出を登録')
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel('保存')
            ->modalCancelActionLabel('キャンセル')
            ->schema($this->outingForm(...))
            ->fillForm(fn (): array => [
                'user_id' => $this->viewer()->id,
                'departs_at' => CarbonImmutable::now()->format('H:i'),
                'returns_on' => CarbonImmutable::today()->format('Y-m-d'),
            ])
            ->action(function (array $data, Action $action): void {
                if ($this->run(fn (ActivityBoard $board) => $board->save($this->viewer(), $data), '外出を登録しました', $action)) {
                    // an outing is always today's: show it
                    $this->showToday();
                }
            });
    }

    public function editAction(): Action
    {
        return Action::make('edit')
            ->label('編集')
            ->iconButton()
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->modalHeading('外出予定を編集')
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel('保存')
            ->modalCancelActionLabel('キャンセル')
            ->visible(fn (array $arguments): bool => $this->allows($arguments))
            ->schema($this->outingForm(...))
            ->fillForm(function (array $arguments): array {
                $outing = $this->changeable($arguments);

                return $outing === null ? [] : [
                    'user_id' => $outing->user_id,
                    'departs_at' => ActivitySchedule::hm($outing->departs_at),
                    'returns_on' => $outing->comesBackOn()->format('Y-m-d'),
                    'returns_at' => ActivitySchedule::hm($outing->returns_at),
                    'reason' => $outing->reason,
                ];
            })
            ->action(function (array $data, array $arguments, Action $action): void {
                $this->run(fn (ActivityBoard $board) => $board->save($this->viewer(), $data, $this->outing($arguments)), '外出予定を保存しました', $action);
            });
    }

    public function returnAction(): Action
    {
        return Action::make('return')
            ->label('帰社')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->button()
            ->size('sm')
            ->color('success')
            // on the row before and after 帰社 (user 2026-12-03); greyed out once 帰社済
            ->visible(fn (array $arguments): bool => $this->returnState($arguments) !== null)
            ->disabled(fn (array $arguments): bool => $this->returnState($arguments) !== false)
            ->action(function (array $arguments): void {
                $this->run(fn (ActivityBoard $board) => $board->markReturned($this->viewer(), $this->outing($arguments)), '帰社にしました');
            });
    }

    /** 通知 (user 2026-12-04): on the row of someone else who is out; pressed once, then greyed out (通知設定済). */
    public function watchAction(): Action
    {
        return Action::make('watch')
            ->label(fn (array $arguments): string => $this->watchState($arguments) === true ? '通知設定済' : '通知')
            ->icon(fn (array $arguments): Heroicon => $this->watchState($arguments) === true ? Heroicon::OutlinedBellAlert : Heroicon::OutlinedBell)
            ->button()
            ->size('sm')
            ->color('gray')
            ->visible(fn (array $arguments): bool => $this->watchState($arguments) !== null)
            ->disabled(fn (array $arguments): bool => $this->watchState($arguments) !== false)
            ->action(function (array $arguments): void {
                $this->run(fn (ActivityBoard $board) => $board->watch($this->viewer(), $this->outing($arguments)), '帰社したら通知します');
            });
    }

    public function undoReturnAction(): Action
    {
        return Action::make('undoReturn')
            ->label('帰社を取り消す')
            ->iconButton()
            ->icon(Heroicon::OutlinedArrowUturnRight)
            ->color('gray')
            ->visible(fn (array $arguments): bool => $this->allows($arguments))
            ->action(function (array $arguments): void {
                $this->run(fn (ActivityBoard $board) => $board->undoReturned($this->viewer(), $this->outing($arguments)), '帰社を取り消しました');
            });
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')
            ->label('削除')
            ->iconButton()
            ->icon(Heroicon::OutlinedTrash)
            ->color('gray')
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalIconColor('danger')
            ->modalHeading('この外出予定を削除しますか？')
            ->modalSubmitActionLabel('削除する')
            ->modalSubmitAction(fn (Action $action): Action => $action->color('danger'))
            ->modalCancelActionLabel('キャンセル')
            ->visible(fn (array $arguments): bool => $this->allows($arguments))
            ->action(function (array $arguments): void {
                $this->run(fn (ActivityBoard $board) => $board->delete($this->viewer(), $this->outing($arguments)), '外出予定を削除しました');
            });
    }

    /** @return list<mixed> the fields of 外出予定を追加 / 編集 (the day is always today: no 日付) */
    private function outingForm(): array
    {
        $board = app(ActivityBoard::class);
        $anyone = $board->choosesAnyone($this->viewer());

        return [
            Select::make('user_id')
                ->label('氏名')
                ->options(fn (): array => $board->people())
                ->searchable()
                ->required()
                ->visible($anyone),
            Grid::make(['default' => 1, 'sm' => 3])->schema([
                TimePicker::make('departs_at')->label('外出時刻')->native()->seconds(false),
                // 戻り予定 before 戻り日付, both required (user 2026-12-03); not before the outing (ActivityBoard::save() says so)
                TimePicker::make('returns_at')->label('戻り予定')->native()->seconds(false)->required(),
                DatePicker::make('returns_on')->label('戻り日付')->native()->required(),
            ]),
            TextInput::make('reason')->label('理由')->required()->maxLength(ActivityBoard::MAX_REASON),
        ];
    }

    /** @param  callable(ActivityBoard): mixed  $change */
    private function run(callable $change, string $done, ?Action $action = null): bool
    {
        try {
            $change(app(ActivityBoard::class));
        } catch (ActionNotAllowed $error) {
            Notification::make()->title($error->getMessage())->danger()->send();
            $action?->halt();

            return false;
        }

        Notification::make()->title($done)->success()->send();

        return true;
    }

    /** @param  array<string, mixed>  $arguments */
    private function outing(array $arguments): ActivitySchedule
    {
        $outing = ActivitySchedule::query()->find((int) ($arguments['outing'] ?? 0));

        return $outing ?? throw new ActionNotAllowed('この外出予定は見つかりません。');
    }

    /**
     * Whether the row's buttons are shown / may be used (ActivityBoard checks again when they run).
     *
     * @param  array<string, mixed>  $arguments
     */
    private function allows(array $arguments): bool
    {
        $id = (int) ($arguments['outing'] ?? 0);

        return $this->changeableIds !== null ? in_array($id, $this->changeableIds, true) : $this->changeable($arguments) !== null;
    }

    /**
     * The user's 帰社 button of the row: null = none, true = greyed out (帰社済, or the 外出 time has not come), false = can
     * be pressed.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function returnState(array $arguments): ?bool
    {
        $id = (int) ($arguments['outing'] ?? 0);
        if ($this->returnIds !== null) {
            return $this->returnIds[$id] ?? null;
        }

        $outing = ActivitySchedule::query()->find($id);

        $board = app(ActivityBoard::class);

        return $outing !== null && $board->marksReturn($this->viewer(), $outing) ? ! $board->returnsNow($outing) : null;
    }

    /**
     * The user's 通知 button of the row: null = none, true = greyed out (pressed already), false = can be pressed.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function watchState(array $arguments): ?bool
    {
        $id = (int) ($arguments['outing'] ?? 0);
        if ($this->watchIds !== null) {
            return $this->watchIds[$id] ?? null;
        }

        $outing = ActivitySchedule::query()->find($id);
        if ($outing === null || ! app(ActivityBoard::class)->canWatch($this->viewer(), $outing)) {
            return null;
        }

        return ActivityReturnWatch::query()->where('activity_schedule_id', $id)->where('user_id', $this->viewer()->id)->exists();
    }

    /** @param  array<string, mixed>  $arguments */
    private function changeable(array $arguments): ?ActivitySchedule
    {
        $outing = ActivitySchedule::query()->find((int) ($arguments['outing'] ?? 0));

        return $outing !== null && app(ActivityBoard::class)->canChange($this->viewer(), $outing) ? $outing : null;
    }

    private function viewer(): User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : abort(403);
    }
}
