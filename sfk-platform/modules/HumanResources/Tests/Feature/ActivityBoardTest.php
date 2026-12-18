<?php

/*
 * 行先掲示板 (user, 2026-12-03): who is out of the company, why and when they come back — for every user, opened from
 * the icon next to the bell. 外出予定 are always today's and come back on 戻り日付 (today by default); after 帰社 only
 * administrators change them. Below: 休暇・勤怠予定 of today, tomorrow and later (16. 申請管理, as the user may see them).
 */

use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Application\Apps\AppLifecycle;
use Modules\Core\Application\Failures\ActionNotAllowed;
use Modules\Core\Domain\Apps\AppAbility;
use Modules\Core\Domain\Apps\AppStatus;
use Modules\Core\Domain\Apps\PermissionSubject;
use Modules\Core\Domain\People\EmploymentStatus;
use Modules\Core\Filament\Support\ThemeAssets;
use Modules\Core\Models\BusinessApp;
use Modules\HumanResources\Application\ActivitySchedules\ActivityBoard;
use Modules\HumanResources\Domain\ActivitySchedules\OutingStatus;
use Modules\HumanResources\Domain\LeaveRequests\LeaveRequestStatus;
use Modules\HumanResources\Filament\Pages\ActivityBoardPage;
use Modules\HumanResources\Filament\Resources\LeaveRequests\LeaveRequestResource;
use Modules\HumanResources\Models\ActivitySchedule;
use Modules\HumanResources\Models\LeaveRequest;

beforeEach(function () {
    Filament::setCurrentPanel('erp');
    $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00'));
    $this->employee = grantDashboards(User::factory()->create(['name' => '外出 太郎']), 'erp');
    $this->colleague = grantDashboards(User::factory()->create(['name' => '同僚 花子']), 'erp');
    $this->admin = grantDashboards(User::factory()->admin()->create(['name' => '管理 次郎']), 'erp');
});

function outing(User $user, array $values = []): ActivitySchedule
{
    return ActivitySchedule::query()->create([
        'user_id' => $user->id, 'scheduled_on' => '2026-12-03', 'departs_at' => '09:00', 'returns_on' => '2026-12-03', 'returns_at' => '15:00',
        'reason' => '取引先訪問', 'created_by' => $user->id, ...$values,
    ]);
}

function publishLeaveRequests(): void
{
    app(AppLifecycle::class)->syncWithCode([LeaveRequestResource::appCode() => LeaveRequestResource::appName()], [LeaveRequestResource::appCode() => LeaveRequestResource::appSettingDefaults()]);
    BusinessApp::query()->where('code', LeaveRequestResource::appCode())->get()->each(function (BusinessApp $app): void {
        $app->forceFill(['status' => AppStatus::Published])->save();
        $app->permissions()->create(['subject_type' => PermissionSubject::Everyone, AppAbility::View->column() => true]);
    });
}

function leave(User $user, string $day, string $category, LeaveRequestStatus $status): void
{
    LeaveRequest::query()->create(['request_type' => '休暇申請', 'applicant_id' => $user->id, 'category' => $category, 'target_on' => $day, 'reason' => '私用'])
        ->forceFill(['status' => $status])->save();
}

it('opens for every signed-in user as 行先掲示板, from the sidebar and the labelled button next to the bell', function () {
    $this->get('/erp/schedule')->assertRedirect();

    $this->actingAs($this->employee);
    $this->get('/erp/schedule')->assertOk()
        ->assertSee('行先掲示板')
        ->assertSeeInOrder(['あなた', '外出を登録', '在席状況', '休暇・勤怠予定'])
        ->assertDontSee('外出一覧')
        ->assertSee('2026年12月3日（木）')
        ->assertDontSee('行動予定');

    // top bar of the dashboard's home: labelled, before the bell, with the number of people out now
    outing($this->colleague);
    $this->get('/erp')->assertOk()
        ->assertSee('data-sfk-board-link', false)->assertSee(route('filament.erp.pages.schedule'), false)
        ->assertSee('sfk-board-trigger-label', false)->assertSee('<span class="fi-sr-only">外出中</span>1', false);
    // the sidebar of every screen: after 会社カレンダー, before メッセージ, with its own icon and the same number
    $this->get('/erp/calendar')->assertOk()->assertSee('sfk-board-icon', false)
        ->assertSeeInOrder(['会社カレンダー', '行先掲示板', 'メッセージ'])
        ->assertDontSee('sfk-board-sidebar', false);
    expect(ActivityBoardPage::getNavigationBadge())->toBe('1');

    // nobody out: no number
    ActivitySchedule::query()->update(['returned_at' => now()]);
    expect(ActivityBoardPage::getNavigationBadge())->toBeNull()
        ->and(app(ActivityBoard::class)->outNow())->toBe(0);
});

it('draws the whiteboard: everyone with where they are, the viewer first, a coarse 休暇 for everyone', function () {
    publishLeaveRequests();
    $third = grantDashboards(User::factory()->create(['name' => '午後 三郎']), 'erp');
    $fourth = grantDashboards(User::factory()->create(['name' => '予定 四郎']), 'erp');
    $late = grantDashboards(User::factory()->create(['name' => '超過 五郎']), 'erp');
    outing($this->colleague, ['reason' => '銀行', 'returns_at' => '11:30']);
    outing($fourth, ['departs_at' => '13:00', 'returns_at' => '15:00', 'reason' => '展示会']);
    outing($late, ['departs_at' => '08:00', 'returns_at' => '09:30', 'reason' => '郵便局']);
    leave($this->admin, '2026-12-03', '有給休暇', LeaveRequestStatus::Approved);
    leave($third, '2026-12-03', '半有給(午後有給)', LeaveRequestStatus::Pending);
    $returned = outing($this->employee, ['departs_at' => '08:00', 'returns_at' => '09:00']);
    $returned->forceFill(['returned_at' => '2026-12-03 09:15'])->save();

    $cards = collect(app(ActivityBoard::class)->whiteboard(CarbonImmutable::today(), $this->employee, app(ActivityBoard::class)->day(CarbonImmutable::today(), $this->employee)))
        ->keyBy('name');
    // the viewer first, then 超過, 外出中, 休暇, 外出予定 and 在社 (by reading within each)
    expect($cards->take(6)->map(fn (array $card): string => $card['presence']->value)->values()->all())->toBe(['in', 'overdue', 'out', 'leave', 'leave', 'planned'])
        ->and($cards->keys()->first())->toBe('外出 太郎')
        ->and($cards['外出 太郎']['is_me'])->toBeTrue()
        ->and($cards['外出 太郎']['label'])->toBe('在社')
        ->and($cards['外出 太郎']['returned'])->toBe('09:15')
        ->and($cards['超過 五郎']['label'])->toBe('戻り予定超過')
        ->and($cards['同僚 花子']['label'])->toBe('外出中')
        ->and($cards['同僚 花子']['reason'])->toBe('銀行')
        ->and($cards['同僚 花子']['returns'])->toBe('11:30')
        ->and($cards['同僚 花子']['can_watch'])->toBeTrue()
        // 休暇 of 16. 申請管理 for everyone, only coarse (not 有給 / 欠勤)
        ->and($cards['管理 次郎']['label'])->toBe('休暇')
        ->and($cards['午後 三郎']['label'])->toBe('午後休')
        ->and($cards['予定 四郎']['label'])->toBe('外出予定');

    // the page: the employee's own status and the cards; the request's category stays hidden
    $this->actingAs($this->employee);
    $this->get('/erp/schedule')->assertOk()
        ->assertSeeInOrder(['あなた', '在社', '帰社 09:15'])
        // 外出中 first and chosen at first, then 在社 and すべて (user 2026-12-18)
        ->assertSeeInOrder(['在席状況', '外出中', '在社', 'すべて'])
        ->assertSee("show: 'out'", false)
        ->assertSee(['管理 次郎', '午後休', '展示会'])
        ->assertDontSee('有給休暇')
        ->assertDontSee('半有給');

    // another day: nobody can be 在社 then — no 在社 filter, no status for those without an entry
    $other = collect(app(ActivityBoard::class)->whiteboard(CarbonImmutable::parse('2026-12-10'), $this->employee, []))->keyBy('name');
    expect($other['同僚 花子']['label'])->toBe('');
});

it('shows everyone\'s outings of the day, with reason, return and where they are', function () {
    outing($this->colleague, ['reason' => '銀行', 'returns_at' => '11:30']);
    outing($this->colleague, ['scheduled_on' => '2026-12-02', 'returns_on' => '2026-12-02', 'reason' => '昨日の外出']);
    // a trip of three days: on the board every day until it ends
    outing($this->employee, ['reason' => '出張', 'returns_on' => '2026-12-05', 'returns_at' => '18:00']);

    $this->actingAs($this->employee);
    $this->get('/erp/schedule')->assertOk()
        ->assertSeeInOrder(['同僚 花子', '外出中', '銀行', '戻り', '11:30'])
        ->assertSeeInOrder(['出張', '12/5 18:00'])
        ->assertDontSee('昨日の外出');

    $this->get('/erp/schedule?date=2026-12-04')->assertOk()->assertSee('出張')->assertSee('12/5 18:00')->assertDontSee('銀行');
    $this->get('/erp/schedule?date=2026-12-06')->assertOk()->assertDontSee('出張');
    $this->get('/erp/schedule?date=2026-12-02')->assertOk()->assertSee('昨日の外出');
    // a date that is no date: today
    $this->get('/erp/schedule?date=2026-02-31')->assertOk()->assertSee('2026年12月3日');
});

it('tells where a person is', function () {
    $status = fn (string $leaves, ?string $departs, string $back, ?string $returns, bool $returned = false): OutingStatus => OutingStatus::of($leaves, $departs, $back, $returns, $returned, '2026-12-03', '10:00');

    expect($status('2026-12-03', '09:00', '2026-12-03', '15:00'))->toBe(OutingStatus::Out)
        ->and($status('2026-12-03', '13:00', '2026-12-03', '15:00'))->toBe(OutingStatus::Planned)
        ->and($status('2026-12-03', '08:00', '2026-12-03', '09:30'))->toBe(OutingStatus::Overdue)
        ->and($status('2026-12-03', null, '2026-12-03', null))->toBe(OutingStatus::Out)
        ->and($status('2026-12-01', '09:00', '2026-12-05', '09:00'))->toBe(OutingStatus::Out)
        ->and($status('2026-12-01', '09:00', '2026-12-02', '15:00'))->toBe(OutingStatus::Overdue)
        ->and($status('2026-12-03', '09:00', '2026-12-03', '09:30', returned: true))->toBe(OutingStatus::Returned);
});

it('adds an outing for today with 戻り日付 today by default — no 日付 and no 直帰', function () {
    $this->actingAs($this->employee);

    Livewire::test(ActivityBoardPage::class, ['day' => '2026-12-01'])
        ->mountAction(TestAction::make('add'))
        ->assertSchemaStateSet(['returns_on' => '2026-12-03', 'departs_at' => '10:00'])
        ->assertFormFieldDoesNotExist('scheduled_on')
        ->assertFormFieldDoesNotExist('no_return')
        ->assertFormFieldDoesNotExist('user_id')
        // 戻り予定 before 戻り日付 (user 2026-12-03)
        ->tap(fn ($page) => expect(array_keys($page->instance()->getSchema($page->instance()->getMountedActionSchemaName())->getFlatFields()))
            ->toBe(['departs_at', 'returns_at', 'returns_on', 'reason']))
        ->setActionData(['returns_at' => '12:00', 'reason' => '郵便局'])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        // the board moves to today, where the outing is
        ->assertSet('day', '2026-12-03');

    $saved = ActivitySchedule::query()->sole();
    expect($saved->user_id)->toBe($this->employee->id)
        ->and($saved->scheduled_on->format('Y-m-d'))->toBe('2026-12-03')
        ->and($saved->returns_on?->format('Y-m-d'))->toBe('2026-12-03')
        ->and(ActivitySchedule::hm($saved->returns_at))->toBe('12:00')
        ->and($saved->created_by)->toBe($this->employee->id);

    // what a page might send counts for nothing: the day is today, the person the employee
    app(ActivityBoard::class)->save($this->employee, ['user_id' => $this->colleague->id, 'scheduled_on' => '2026-11-01', 'returns_at' => '17:00', 'reason' => '別件']);
    $other = ActivitySchedule::query()->where('reason', '別件')->sole();
    expect($other->user_id)->toBe($this->employee->id)
        ->and($other->scheduled_on->format('Y-m-d'))->toBe('2026-12-03')
        ->and($other->returns_on?->format('Y-m-d'))->toBe('2026-12-03');
});

it('checks the reason, 戻り日付 and the times', function () {
    $this->actingAs($this->employee);

    Livewire::test(ActivityBoardPage::class)
        ->callAction(TestAction::make('add'), data: ['returns_on' => '2026-12-02', 'returns_at' => '12:00', 'reason' => '訪問']);
    Livewire::test(ActivityBoardPage::class)
        ->callAction(TestAction::make('add'), data: ['departs_at' => '14:00', 'returns_on' => '2026-12-03', 'returns_at' => '13:00', 'reason' => '訪問']);
    Livewire::test(ActivityBoardPage::class)
        ->callAction(TestAction::make('add'), data: ['returns_on' => '2026-12-03', 'returns_at' => '12:00', 'reason' => ''])
        ->assertHasActionErrors(['reason' => 'required']);
    // 戻り予定 is required, on the form and on the server
    Livewire::test(ActivityBoardPage::class)
        ->callAction(TestAction::make('add'), data: ['returns_on' => '2026-12-03', 'returns_at' => null, 'reason' => '訪問'])
        ->assertHasActionErrors(['returns_at' => 'required']);
    expect(fn () => app(ActivityBoard::class)->save($this->employee, ['returns_on' => '2026-12-03', 'reason' => '訪問']))->toThrow(ActionNotAllowed::class, '戻り予定を入力してください。');

    expect(ActivitySchedule::query()->count())->toBe(0);

    // coming back another day: an earlier time than the departure is fine
    app(ActivityBoard::class)->save($this->employee, ['departs_at' => '14:00', 'returns_on' => '2026-12-04', 'returns_at' => '09:00', 'reason' => '出張']);
    expect(ActivitySchedule::query()->sole()->reason)->toBe('出張');
});

it('changes, marks 帰社 and deletes the own outings until 帰社 — afterwards administrators only', function () {
    $own = outing($this->employee);
    $other = outing($this->colleague, ['reason' => '他人の予定']);
    $this->actingAs($this->employee);

    Livewire::test(ActivityBoardPage::class)
        ->assertActionVisible(TestAction::make('return')->arguments(['outing' => $own->id]))
        ->assertActionVisible(TestAction::make('edit')->arguments(['outing' => $own->id]))
        ->assertActionHidden(TestAction::make('edit')->arguments(['outing' => $other->id]))
        ->assertActionHidden(TestAction::make('delete')->arguments(['outing' => $other->id]))
        ->callAction(TestAction::make('edit')->arguments(['outing' => $own->id]), data: ['departs_at' => '09:00', 'returns_on' => '2026-12-03', 'returns_at' => '16:00', 'reason' => '訪問（延長）'])
        ->assertHasNoActionErrors();
    expect($own->fresh()->reason)->toBe('訪問（延長）');

    // before leaving (外出予定) the 帰社 button is there too, greyed out until the 外出 time
    $planned = outing($this->employee, ['departs_at' => '13:00', 'returns_at' => '15:00', 'reason' => '午後の訪問']);
    Livewire::test(ActivityBoardPage::class)
        ->assertActionVisible(TestAction::make('return')->arguments(['outing' => $planned->id]))
        ->assertActionDisabled(TestAction::make('return')->arguments(['outing' => $planned->id]));

    Livewire::test(ActivityBoardPage::class)->callAction(TestAction::make('return')->arguments(['outing' => $own->id]));
    expect($own->fresh()->returned_at?->format('H:i'))->toBe('10:00');

    // 帰社済: the 帰社 button stays, greyed out; no 編集, 帰社を取り消す or 削除 for the employee — on the page and on the server
    // (the card now shows the afternoon's 外出予定, the outing that matters next)
    $this->get('/erp/schedule')->assertOk()->assertSee('午後の訪問')->assertSee('sfk-wb-actions', false);
    Livewire::test(ActivityBoardPage::class)
        ->assertActionVisible(TestAction::make('return')->arguments(['outing' => $own->id]))
        ->assertActionDisabled(TestAction::make('return')->arguments(['outing' => $own->id]))
        ->assertActionHidden(TestAction::make('return')->arguments(['outing' => $other->id]))
        ->assertActionHidden(TestAction::make('edit')->arguments(['outing' => $own->id]))
        ->assertActionHidden(TestAction::make('undoReturn')->arguments(['outing' => $own->id]))
        ->assertActionHidden(TestAction::make('delete')->arguments(['outing' => $own->id]));
    $board = app(ActivityBoard::class);
    expect(fn () => $board->markReturned($this->employee, $own->fresh()))->toThrow(ActionNotAllowed::class, 'すでに帰社済です。')
        ->and(fn () => $board->save($this->employee, ['reason' => '後から変更'], $own->fresh()))->toThrow(ActionNotAllowed::class)
        ->and(fn () => $board->undoReturned($this->employee, $own->fresh()))->toThrow(ActionNotAllowed::class)
        ->and(fn () => $board->delete($this->employee, $own->fresh()))->toThrow(ActionNotAllowed::class)
        ->and(fn () => $board->delete($this->employee, $other))->toThrow(ActionNotAllowed::class)
        ->and(fn () => $board->markReturned($this->employee, $other))->toThrow(ActionNotAllowed::class);
    expect($own->fresh()->returned_at)->not->toBeNull()->and($other->fresh()->returned_at)->toBeNull();

    // administrators: anyone's, after 帰社 too, and outings for another person
    $this->actingAs($this->admin);
    Livewire::test(ActivityBoardPage::class)
        ->assertActionVisible(TestAction::make('undoReturn')->arguments(['outing' => $own->id]))
        ->assertActionVisible(TestAction::make('edit')->arguments(['outing' => $own->id]))
        ->callAction(TestAction::make('undoReturn')->arguments(['outing' => $own->id]));
    expect($own->fresh()->returned_at)->toBeNull();

    Livewire::test(ActivityBoardPage::class)
        ->callAction(TestAction::make('delete')->arguments(['outing' => $other->id]));
    Livewire::test(ActivityBoardPage::class)
        ->callAction(TestAction::make('add'), data: ['user_id' => $this->colleague->id, 'returns_on' => '2026-12-03', 'returns_at' => '17:00', 'reason' => '代理で登録']);

    expect(ActivitySchedule::query()->whereKey($other->id)->exists())->toBeFalse()
        ->and(ActivitySchedule::query()->where('reason', '代理で登録')->value('user_id'))->toBe($this->colleague->id);
});

it('marks 帰社 only at or after 外出 — also when 外出 is changed afterwards', function () {
    $later = outing($this->employee, ['departs_at' => '10:30', 'returns_at' => '12:00']);
    $board = app(ActivityBoard::class);
    $this->actingAs($this->employee);

    // 10:00, 外出 10:30: the button is greyed out, the page redraws at 10:30:01 to turn it on; the server refuses too
    Livewire::test(ActivityBoardPage::class)
        ->assertActionDisabled(TestAction::make('return')->arguments(['outing' => $later->id]))
        ->assertSee('setTimeout(() => $wire.$refresh(), 1801000)', false)
        ->callAction(TestAction::make('return')->arguments(['outing' => $later->id]));
    expect($later->fresh()->returned_at)->toBeNull()
        ->and(fn () => $board->markReturned($this->employee, $later->fresh()))->toThrow(ActionNotAllowed::class, ActivityBoard::RETURN_BEFORE_DEPARTURE);

    // the same minute is fine: the button turns on
    $this->travelTo(CarbonImmutable::parse('2026-12-03 10:30:20'));
    Livewire::test(ActivityBoardPage::class)
        ->assertActionEnabled(TestAction::make('return')->arguments(['outing' => $later->id]))
        ->assertDontSee('$wire.$refresh()', false);
    $board->markReturned($this->employee, $later->fresh());
    expect($later->fresh()->returned_at?->format('H:i'))->toBe('10:30');

    // an administrator cannot move the 外出 of a 帰社済 outing past its 帰社
    expect(fn () => $board->save($this->admin, ['departs_at' => '11:00', 'returns_on' => '2026-12-03', 'returns_at' => '12:00', 'reason' => '訪問'], $later->fresh()))
        ->toThrow(ActionNotAllowed::class, ActivityBoard::RETURN_BEFORE_DEPARTURE);
    $board->save($this->admin, ['departs_at' => '10:15', 'returns_on' => '2026-12-03', 'returns_at' => '12:00', 'reason' => '訪問'], $later->fresh());
    expect(ActivitySchedule::hm($later->fresh()->departs_at))->toBe('10:15');

    // without 外出時刻: any time of the day
    $open = outing($this->employee, ['departs_at' => null]);
    $board->markReturned($this->employee, $open);
    expect($open->fresh()->returned_at)->not->toBeNull();
});

it('does not let administrators enter outings for people who left or スーパー管理者', function () {
    $left = User::factory()->create(['employment_status' => EmploymentStatus::Retired]);
    $root = User::factory()->superAdmin()->create();
    $board = app(ActivityBoard::class);

    expect($board->people())->toHaveKey($this->employee->id)->not->toHaveKey($left->id)->not->toHaveKey($root->id)
        ->and(fn () => $board->save($this->admin, ['user_id' => $left->id, 'returns_at' => '17:00', 'reason' => 'x']))->toThrow(ActionNotAllowed::class, 'この従業員の外出予定は登録できません。');
});

it('lists 休暇・勤怠予定 of today, tomorrow and later, as the user may see the requests', function () {
    publishLeaveRequests();
    $this->actingAs($this->colleague);
    leave($this->colleague, '2026-12-03', '有給休暇', LeaveRequestStatus::Approved);
    leave($this->colleague, '2026-12-04', '特別休暇', LeaveRequestStatus::Pending);
    leave($this->colleague, '2026-12-20', '慶弔休暇', LeaveRequestStatus::Approved);
    leave($this->colleague, '2026-12-01', '過去の休暇', LeaveRequestStatus::Approved);
    // 申請前 (a draft) is not shown
    LeaveRequest::query()->create(['request_type' => '休暇申請', 'applicant_id' => $this->colleague->id, 'category' => '下書きの休暇', 'target_on' => '2026-12-03', 'reason' => '私用']);

    $this->actingAs($this->admin);
    $this->get('/erp/schedule')->assertOk()
        ->assertSeeInOrder(['在席状況', '休暇・勤怠予定',
            '今日 12月3日（木）', '同僚 花子', '有給休暇', '承認済',
            '明日 12月4日（金）', '特別休暇', '申請中',
            '今後の予定', '12/20（日）', '慶弔休暇'])
        ->assertDontSee('過去の休暇')
        ->assertDontSee('下書きの休暇');

    // the same, whatever day the outings show
    $this->get('/erp/schedule?date=2026-12-10')->assertOk()->assertSee('有給休暇')->assertSee('慶弔休暇');

    // an employee sees only their own requests (16. 申請管理's rule)
    $this->actingAs($this->employee);
    $this->get('/erp/schedule')->assertOk()->assertDontSee('有給休暇')
        // empty tables: the short message only (user 2026-12-18)
        ->assertSee('この期間の休暇・勤怠の予定はありません')
        ->assertDontSee('申請管理で申請・承認された休暇や遅刻・早退があると');
});

it('draws the board with the same number of queries for one outing or many', function () {
    publishLeaveRequests();
    $this->actingAs($this->employee);
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(ActivityBoardPage::class)->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    outing($this->employee);
    leave($this->employee, '2026-12-03', '有給休暇', LeaveRequestStatus::Approved);
    $one = $count();
    foreach (range(1, 8) as $i) {
        outing($i % 2 === 0 ? $this->employee : $this->colleague, ['reason' => '訪問'.$i]);
        leave($this->employee, '2026-12-'.(10 + $i), '休暇'.$i, LeaveRequestStatus::Approved);
    }

    expect($count())->toBe($one);
});

it('puts its styles into the theme and redraws live', function () {
    expect(ThemeAssets::bundle()['css'])->toContain('.sfk-board-absences')->not->toContain('.sfk-board-grid')
        ->and(ActivityBoardPage::liveTables())->toContain('activity_schedules', 'leave_requests');

    $this->actingAs($this->employee);
    $this->get('/erp/schedule')->assertSee('data-sfk-live', false);
});

it('lets others press 通知 once on the row of someone out, and tells them at 帰社', function () {
    $out = outing($this->employee, ['reason' => '銀行']);
    $planned = outing($this->employee, ['departs_at' => '11:00', 'reason' => '午後の訪問']);
    $third = grantDashboards(User::factory()->create(['name' => '第三 次郎']), 'erp');

    // the person themselves: no 通知 on their own row; others: only while they are out (not before 外出)
    $this->actingAs($this->employee);
    Livewire::test(ActivityBoardPage::class)
        ->assertActionHidden(TestAction::make('watch')->arguments(['outing' => $out->id]));

    $this->actingAs($this->colleague);
    Livewire::test(ActivityBoardPage::class)
        ->assertActionHidden(TestAction::make('watch')->arguments(['outing' => $planned->id]))
        ->assertActionEnabled(TestAction::make('watch')->arguments(['outing' => $out->id]))
        ->callAction(TestAction::make('watch')->arguments(['outing' => $out->id]))
        ->assertNotified('帰社したら通知します');

    // once per row: greyed out afterwards, refused by the server too
    Livewire::test(ActivityBoardPage::class)
        ->assertActionDisabled(TestAction::make('watch')->arguments(['outing' => $out->id]))
        ->assertSee('通知設定済');
    $board = app(ActivityBoard::class);
    expect(fn () => $board->watch($this->colleague, $out->fresh()))->toThrow(ActionNotAllowed::class, '通知はすでに設定済みです。')
        ->and(fn () => $board->watch($this->employee, $out->fresh()))->toThrow(ActionNotAllowed::class)
        ->and(fn () => $board->watch($this->colleague, $planned->fresh()))->toThrow(ActionNotAllowed::class);
    $board->watch($third, $out->fresh());

    // 帰社: everyone who pressed it is told, once
    $this->travelTo(CarbonImmutable::parse('2026-12-03 13:45'));
    $board->markReturned($this->employee, $out->fresh());

    foreach ([$this->colleague, $third] as $watcher) {
        $notices = $watcher->fresh()->notifications;
        expect($notices)->toHaveCount(1)
            ->and($notices->first()->data['title'])->toBe('外出 太郎さんが帰社しました')
            ->and($notices->first()->data['body'])->toBe('帰社 13:45（銀行）')
            ->and($notices->first()->data['kind'])->toBe(ActivityBoard::NOTIFICATION);
    }
    expect($this->employee->fresh()->notifications)->toHaveCount(0)
        ->and($this->admin->fresh()->notifications)->toHaveCount(0);

    // 帰社済: no 通知 button any more; undone and marked again, nobody is told twice
    Livewire::test(ActivityBoardPage::class)
        ->assertActionHidden(TestAction::make('watch')->arguments(['outing' => $out->id]));
    $board->undoReturned($this->admin, $out->fresh());
    $board->markReturned($this->employee, $out->fresh());
    expect($this->colleague->fresh()->notifications)->toHaveCount(1);
});

it('leaves out the one who marks 帰社 themselves and works for 戻り予定超過 too', function () {
    $late = outing($this->employee, ['returns_at' => '09:30']);
    $board = app(ActivityBoard::class);

    expect($board->day(CarbonImmutable::today(), $this->admin)[0]['status'])->toBe(OutingStatus::Overdue);
    $board->watch($this->admin, $late);
    $board->watch($this->colleague, $late);

    // an administrator who pressed 通知 and marks the 帰社 is not told about their own click
    $board->markReturned($this->admin, $late->fresh());
    expect($this->admin->fresh()->notifications)->toHaveCount(0)
        ->and($this->colleague->fresh()->notifications)->toHaveCount(1);
});
