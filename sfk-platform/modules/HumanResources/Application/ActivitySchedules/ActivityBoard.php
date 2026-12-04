<?php

declare(strict_types=1);

namespace Modules\HumanResources\Application\ActivitySchedules;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Core\Access\UserType;
use Modules\Core\Application\Cache\DataCache;
use Modules\Core\Application\Cache\ReferenceCache;
use Modules\Core\Application\Notifications\Notice;
use Modules\Core\Application\Notifications\Notifier;
use Modules\Core\Domain\People\EmploymentStatus;
use Modules\HumanResources\Application\HrActionNotAllowed;
use Modules\HumanResources\Domain\ActivitySchedules\OutingStatus;
use Modules\HumanResources\Domain\ActivitySchedules\Presence;
use Modules\HumanResources\Domain\LeaveRequests\LeaveRequestStatus;
use Modules\HumanResources\Models\ActivityReturnWatch;
use Modules\HumanResources\Models\ActivitySchedule;
use Modules\HumanResources\Models\LeaveRequest;

/**
 * 行先掲示板 (user, 2026-12-03): who is out of the company, why and when they come back. Every signed-in user sees the
 * whole board and enters their own 外出予定 — always for today, coming back on 戻り日付 (today unless they say so) at
 * 戻り予定. Until 帰社 the person, whoever entered it and administrators change, mark 帰社 or delete it; once 帰社済 only
 * administrators may (user, 2026-12-03). Administrators may enter outings for anyone. While someone is out, every other
 * user may press 通知 on their row once and gets a 通知 when they come back (帰社, user 2026-12-04).
 */
final class ActivityBoard
{
    /** The kind of the 帰社 通知 (registered by the module). */
    public const NOTIFICATION = 'hr.activity-board.returned';

    /** the board's route (ActivityBoardPage on the erp panel), the 通知's link */
    public const ROUTE = 'filament.erp.pages.schedule';

    public const MAX_REASON = 200;

    public const RETURN_BEFORE_DEPARTURE = '帰社時刻は外出時刻以降にしてください。';

    public function __construct(private readonly Notifier $notifier) {}

    /**
     * The outings of a day — those that start on it or are still running through it (a trip of several days) — by
     * departure (those without one first), then by entry; two queries (the outings, the viewer's 帰社通知 among them).
     * can_watch: the viewer's 通知 button is on the row (someone else, out); watching: they pressed it already.
     *
     * @return list<array{id: int, user_id: int, name: string, reason: string, departs: string|null, leaves: string, comes_back: string, returns: string|null, returned: string|null, status: OutingStatus, can_change: bool, can_return: bool, can_watch: bool, watching: bool}>
     */
    public function day(CarbonImmutable $day, User $viewer, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $date = $day->format('Y-m-d');

        $outings = ActivitySchedule::query()
            ->with('user:id,name')
            ->whereDate('scheduled_on', '<=', $date)
            ->where(fn (Builder $query) => $query->whereDate('returns_on', '>=', $date)
                ->orWhere(fn (Builder $query) => $query->whereNull('returns_on')->whereDate('scheduled_on', $date)))
            ->orderBy('scheduled_on')
            ->orderByRaw('departs_at is not null')->orderBy('departs_at')->orderBy('id')
            ->get();

        $watching = $outings->isEmpty() ? [] : array_flip(ActivityReturnWatch::query()
            ->where('user_id', $viewer->id)
            ->whereIn('activity_schedule_id', $outings->modelKeys())
            ->pluck('activity_schedule_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());

        $rows = [];
        foreach ($outings as $outing) {
            $departs = ActivitySchedule::hm($outing->departs_at);
            $returns = ActivitySchedule::hm($outing->returns_at);
            $leaves = $outing->scheduled_on->format('Y-m-d');
            $comesBack = $outing->comesBackOn()->format('Y-m-d');
            $status = OutingStatus::of($leaves, $departs, $comesBack, $returns, $outing->returned_at !== null, $now->format('Y-m-d'), $now->format('H:i'));
            $rows[] = [
                'id' => $outing->id,
                'user_id' => $outing->user_id,
                'name' => (string) $outing->user->name,
                'reason' => $outing->reason,
                'departs' => $departs,
                'leaves' => $leaves,
                'comes_back' => $comesBack,
                'returns' => $returns,
                'returned' => $outing->returned_at?->format('H:i'),
                'status' => $status,
                'can_change' => $this->canChange($viewer, $outing),
                'can_return' => $this->marksReturn($viewer, $outing),
                'can_watch' => $outing->user_id !== $viewer->id && $status->isAway(),
                'watching' => isset($watching[$outing->id]),
            ];
        }

        return $rows;
    }

    /**
     * The whiteboard of the day (user 2026-12-04): every person who may be on the board (people()), with where they are
     * — Presence from the day's outings ($outings, day()) and its 休暇・勤怠 of 16. 申請管理 (申請中 / 承認済; shown to
     * everyone as a coarse label only — 午前休 / 午後休 / 遅刻 / 早退 / 休暇, user 2026-12-04 — never the category, time
     * or reason, which stay behind 申請管理's visibility). The viewer first, then those out (超過 first), on 休暇,
     * 外出予定 and 在社, by reading. Two queries (people through the reference cache).
     *
     * The card's outing (its buttons: 帰社, 通知, 帰社を取り消す, 編集, 削除 — the board has no list of outings any more, user
     * 2026-12-04) is the one that matters most: running now, then later today, else the latest 帰社済.
     *
     * @param  list<array{id: int, user_id: int, name: string, reason: string, departs: string|null, leaves: string, comes_back: string, returns: string|null, returned: string|null, status: OutingStatus, can_change: bool, can_return: bool, can_watch: bool, watching: bool}>  $outings
     * @return list<array{user_id: int, name: string, presence: Presence, label: string, reason: string|null, departs: string|null, returns: string|null, comes_back: string|null, returned: string|null, outing: int|null, can_watch: bool, watching: bool, can_change: bool, can_return: bool, is_me: bool}>
     */
    public function whiteboard(CarbonImmutable $day, User $viewer, array $outings, ?CarbonImmutable $today = null): array
    {
        $isToday = $day->isSameDay($today ?? CarbonImmutable::today());
        $people = ReferenceCache::remember('activity-board:people', fn (): array => $this->people());
        // whoever has an outing on the day is on the board too (someone who left the company since)
        foreach ($outings as $outing) {
            $people[$outing['user_id']] ??= $outing['name'];
        }

        $leaves = [];
        foreach (LeaveRequest::query()
            ->whereDate('target_on', $day->format('Y-m-d'))
            ->whereIn('status', [LeaveRequestStatus::Pending->value, LeaveRequestStatus::Approved->value])
            ->orderBy('id')
            ->get(['applicant_id', 'worker_id', 'request_type', 'category']) as $leave) {
            $leaves[$leave->worker_id ?? $leave->applicant_id] ??= Presence::leaveLabel((string) $leave->request_type, $leave->category);
        }

        $cards = [];
        foreach ($people as $userId => $name) {
            // the outing the card is about: the one that matters most (running, then later today); else the latest 帰社済
            $shown = null;
            $back = null;
            foreach ($outings as $outing) {
                if ($outing['user_id'] !== $userId) {
                    continue;
                }
                $status = Presence::ofOuting($outing['status']);
                if ($status === Presence::In) {
                    $back = $outing;
                } elseif ($shown === null || $status->rank() < Presence::ofOuting($shown['status'])->rank()) {
                    $shown = $outing;
                }
            }

            $presence = $isToday ? Presence::In : Presence::Unknown;
            $label = $presence->label();
            if (isset($leaves[$userId])) {
                [$presence, $label] = [Presence::Leave, $leaves[$userId]];
            } elseif ($back !== null && $presence === Presence::Unknown) {
                [$presence, $label] = [Presence::In, Presence::In->label()];
            }
            if ($shown !== null && ($status = Presence::ofOuting($shown['status']))->rank() < $presence->rank()) {
                [$presence, $label] = [$status, $status->label()];
            }

            $outing = $shown ?? $back;
            $cards[] = [
                'user_id' => $userId,
                'name' => $name,
                'presence' => $presence,
                'label' => $label,
                'reason' => $shown['reason'] ?? null,
                'departs' => $shown['departs'] ?? null,
                'returns' => $shown['returns'] ?? null,
                'comes_back' => $shown['comes_back'] ?? null,
                'returned' => $shown === null ? ($back['returned'] ?? null) : null,
                'outing' => $outing['id'] ?? null,
                'can_watch' => $shown['can_watch'] ?? false,
                'watching' => $shown['watching'] ?? false,
                'can_change' => $outing['can_change'] ?? false,
                'can_return' => $outing['can_return'] ?? false,
                'is_me' => $userId === $viewer->id,
            ];
        }

        usort($cards, fn (array $a, array $b): int => [! $a['is_me'], $a['presence']->rank()] <=> [! $b['is_me'], $b['presence']->rank()]);

        return $cards;
    }

    /**
     * How many people are out now (外出中 / 戻り予定超過) — the badge of the board's buttons on every page: today's
     * outings as plain values through DataCache (bumped by every saved record), the status worked out with the time now.
     */
    public function outNow(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $date = $now->format('Y-m-d');
        $rows = DataCache::remember('activity-board:today:'.$date, fn (): array => ActivitySchedule::query()
            ->whereNull('returned_at')
            ->whereDate('scheduled_on', '<=', $date)
            ->where(fn (Builder $query) => $query->whereDate('returns_on', '>=', $date)
                ->orWhere(fn (Builder $query) => $query->whereNull('returns_on')->whereDate('scheduled_on', $date)))
            ->get(['user_id', 'scheduled_on', 'departs_at', 'returns_on', 'returns_at'])
            ->map(fn (ActivitySchedule $outing): array => [$outing->user_id, $outing->scheduled_on->format('Y-m-d'), ActivitySchedule::hm($outing->departs_at),
                $outing->comesBackOn()->format('Y-m-d'), ActivitySchedule::hm($outing->returns_at)])
            ->all());

        $out = [];
        foreach ($rows as [$userId, $leaves, $departs, $comesBack, $returns]) {
            if (OutingStatus::of($leaves, $departs, $comesBack, $returns, false, $date, $now->format('H:i'))->isAway()) {
                $out[$userId] = true;
            }
        }

        return count($out);
    }

    /**
     * Whether the user changes the outing (編集 / 帰社 / 帰社を取り消す / 削除): until 帰社 their own, one they entered, or any
     * for administrators; once 帰社済 only administrators.
     */
    public function canChange(User $viewer, ActivitySchedule $outing): bool
    {
        if ($this->choosesAnyone($viewer)) {
            return true;
        }

        return $outing->returned_at === null && ($outing->user_id === $viewer->id || $outing->created_by === $viewer->id);
    }

    /**
     * Whose 帰社 button the user has (user 2026-12-03: it stays on the row, greyed out once 帰社済): their own outings, the
     * ones they entered, any for administrators. It can be pressed while the outing is not 帰社済.
     */
    public function marksReturn(User $viewer, ActivitySchedule $outing): bool
    {
        return $this->choosesAnyone($viewer) || $outing->user_id === $viewer->id || $outing->created_by === $viewer->id;
    }

    /** Administrators enter outings for anyone and change any; everyone else their own. */
    public function choosesAnyone(User $viewer): bool
    {
        return $viewer->user_type->isAdministrator();
    }

    /**
     * The people an outing may be for (administrators' choice): 管理者 and 従業員 still working, by reading.
     *
     * @return array<int, string>
     */
    public function people(): array
    {
        return User::query()
            ->whereIn('user_type', [UserType::Admin->value, UserType::Employee->value])
            ->whereIn('employment_status', array_map(
                fn (EmploymentStatus $status): string => $status->value,
                array_filter(EmploymentStatus::cases(), fn (EmploymentStatus $status): bool => $status->canSignIn()),
            ))
            ->orderBy('last_name_kana')->orderBy('first_name_kana')->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Adds (always for today) or changes an outing — checked again here, whatever the form sent.
     *
     * @param  array{user_id?: int|string|null, departs_at?: string|null, returns_on?: string|null, returns_at?: string|null, reason: string}  $data
     */
    public function save(User $viewer, array $data, ?ActivitySchedule $outing = null, ?CarbonImmutable $today = null): ActivitySchedule
    {
        if ($outing !== null && ! $this->canChange($viewer, $outing)) {
            throw new HrActionNotAllowed('この外出予定は変更できません。');
        }

        $userId = $this->choosesAnyone($viewer) && filled($data['user_id'] ?? null)
            ? (int) $data['user_id']
            : ($outing !== null ? $outing->user_id : $viewer->id);
        if ($this->choosesAnyone($viewer) && $userId !== $outing?->user_id && ! array_key_exists($userId, $this->people())) {
            throw new HrActionNotAllowed('この従業員の外出予定は登録できません。');
        }

        $reason = trim((string) $data['reason']);
        if ($reason === '' || mb_strlen($reason) > self::MAX_REASON) {
            throw new HrActionNotAllowed('理由を入力してください（'.self::MAX_REASON.'文字まで）。');
        }

        // the day of the outing: today for a new one, kept for one being changed
        $leaves = $outing !== null ? $outing->scheduled_on : ($today ?? CarbonImmutable::today());
        $comesBack = filled($data['returns_on'] ?? null) ? CarbonImmutable::parse((string) $data['returns_on'])->startOfDay() : $leaves;
        if ($comesBack->lt($leaves)) {
            throw new HrActionNotAllowed('戻り日付は外出の日より後にしてください。');
        }

        $departs = ActivitySchedule::hm($data['departs_at'] ?? null);
        // 戻り予定 is required (user 2026-12-03)
        $returns = ActivitySchedule::hm($data['returns_at'] ?? null);
        if ($returns === null) {
            throw new HrActionNotAllowed('戻り予定を入力してください。');
        }
        if ($comesBack->isSameDay($leaves) && $departs !== null && $returns < $departs) {
            throw new HrActionNotAllowed('戻り予定は外出時刻より後にしてください。');
        }
        // an outing already 帰社済: its 外出 cannot move past the 帰社 (user 2026-12-03)
        if ($outing?->returned_at !== null && ! self::returnsAfterDeparture($leaves, $departs, $outing->returned_at)) {
            throw new HrActionNotAllowed(self::RETURN_BEFORE_DEPARTURE);
        }

        $outing ??= new ActivitySchedule(['created_by' => $viewer->id]);
        $outing->fill([
            'user_id' => $userId,
            'scheduled_on' => $leaves->format('Y-m-d'),
            'departs_at' => $departs,
            'returns_on' => $comesBack->format('Y-m-d'),
            'returns_at' => $returns,
            'reason' => $reason,
            'updated_by' => $viewer->id,
        ])->save();

        return $outing;
    }

    /** 帰社: the person is back (now). */
    public function markReturned(User $viewer, ActivitySchedule $outing, ?CarbonImmutable $now = null): void
    {
        if ($outing->returned_at !== null) {
            throw new HrActionNotAllowed('すでに帰社済です。');
        }
        if (! $this->marksReturn($viewer, $outing)) {
            throw new HrActionNotAllowed('この外出予定は変更できません。');
        }
        $now ??= CarbonImmutable::now();
        // 帰社 at or after 外出 (user 2026-12-03)
        if (! self::returnsAfterDeparture($outing->scheduled_on, ActivitySchedule::hm($outing->departs_at), $now)) {
            throw new HrActionNotAllowed(self::RETURN_BEFORE_DEPARTURE);
        }

        $outing->forceFill(['returned_at' => $now, 'updated_by' => $viewer->id])->save();
        $this->notifyReturn($viewer, $outing, $now);
    }

    /**
     * Whether the user may press 通知 on the outing's row (user 2026-12-04): someone else's outing while they are out
     * (外出中 / 戻り予定超過) — once per row (watch() refuses the second press).
     */
    public function canWatch(User $viewer, ActivitySchedule $outing, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return $outing->user_id !== $viewer->id && OutingStatus::of(
            $outing->scheduled_on->format('Y-m-d'),
            ActivitySchedule::hm($outing->departs_at),
            $outing->comesBackOn()->format('Y-m-d'),
            ActivitySchedule::hm($outing->returns_at),
            $outing->returned_at !== null,
            $now->format('Y-m-d'),
            $now->format('H:i'),
        )->isAway();
    }

    /** 通知: the user is told when the person of the outing comes back — one press per row and user. */
    public function watch(User $viewer, ActivitySchedule $outing, ?CarbonImmutable $now = null): void
    {
        if (! $this->canWatch($viewer, $outing, $now)) {
            throw new HrActionNotAllowed('外出中の人にだけ通知を設定できます。');
        }
        if (ActivityReturnWatch::query()->where('activity_schedule_id', $outing->id)->where('user_id', $viewer->id)->exists()) {
            throw new HrActionNotAllowed('通知はすでに設定済みです。');
        }

        try {
            ActivityReturnWatch::query()->create(['activity_schedule_id' => $outing->id, 'user_id' => $viewer->id]);
        } catch (UniqueConstraintViolationException) {
            // pressed twice at the same moment
            throw new HrActionNotAllowed('通知はすでに設定済みです。');
        }
    }

    /** 帰社: a 通知 to every user who pressed 通知 on the row and was not told yet (the one marking it knows already). */
    private function notifyReturn(User $actor, ActivitySchedule $outing, CarbonImmutable $now): void
    {
        $watches = ActivityReturnWatch::query()
            ->with('user')
            ->where('activity_schedule_id', $outing->id)
            ->whereNull('notified_at')
            ->get();
        if ($watches->isEmpty()) {
            return;
        }

        $name = (string) $outing->user()->value('name');
        $this->notifier->send(
            Notice::make(self::NOTIFICATION)
                ->title($name.'さんが帰社しました')
                ->body('帰社 '.$now->format('H:i').'（'.$outing->reason.'）')
                ->url(route(self::ROUTE))
                ->openLabel('行先掲示板を開く'),
            $watches->map(fn (ActivityReturnWatch $watch): User => $watch->user)->all(),
            // the person may mark their own 帰社; whoever pressed 通知 and marks it themselves is left out by Notifier
            $actor,
        );

        ActivityReturnWatch::query()->whereKey($watches->modelKeys())->update(['notified_at' => $now, 'updated_at' => $now]);
    }

    /** Whether 帰社 can be pressed now: not 帰社済 yet and the 外出 time has come (user 2026-12-03). */
    public function returnsNow(ActivitySchedule $outing, ?CarbonImmutable $now = null): bool
    {
        return $outing->returned_at === null
            && self::returnsAfterDeparture($outing->scheduled_on, ActivitySchedule::hm($outing->departs_at), $now ?? CarbonImmutable::now());
    }

    /**
     * Whether a 帰社 at that moment is at or after the 外出 (day + 外出時刻, to the minute; without 外出時刻, from the
     * start of the day).
     */
    private static function returnsAfterDeparture(CarbonImmutable $leaves, ?string $departs, CarbonImmutable $returned): bool
    {
        return $returned->format('Y-m-d H:i') >= $leaves->format('Y-m-d').' '.($departs ?? '00:00');
    }

    /** 帰社 undone (marked by mistake) — administrators only, as everything after 帰社. */
    public function undoReturned(User $viewer, ActivitySchedule $outing): void
    {
        if (! $this->canChange($viewer, $outing)) {
            throw new HrActionNotAllowed('この外出予定は変更できません。');
        }

        $outing->forceFill(['returned_at' => null, 'updated_by' => $viewer->id])->save();
    }

    public function delete(User $viewer, ActivitySchedule $outing): void
    {
        if (! $this->canChange($viewer, $outing)) {
            throw new HrActionNotAllowed('この外出予定は削除できません。');
        }

        $outing->delete();
    }
}
