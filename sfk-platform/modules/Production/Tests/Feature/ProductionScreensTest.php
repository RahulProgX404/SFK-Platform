<?php

/*
 * The screens of 08 日報入力, 12 製袋予定管理 and 14 事故報告管理 (SYSTEM_BRAIN APP_08 / APP_12 / APP_14): the apps
 * register with the switches of their legacy templates; a daily report (one per task, entered in the quick-entry panel —
 * no create page) costs its task, a 残業 task as overtime (BR-PR-01..04), shows employees their own reports only, requires the task inputs (BR-PR-05), moves the job's status (BR-PR-06), totals and box stock (BR-PR-07) on every save and delete without
 * counting twice, and hides the costs from employees; the schedule is drawn as Gantt charts (カスタマイズ形式 views); an
 * incident totals its damage.
 */

use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Testing\Constraints\SeeInOrder;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Core\Application\Apps\AppDiscovery;
use Modules\Core\Application\Apps\AppLifecycle;
use Modules\Core\Application\Calendar\CompanyCalendar;
use Modules\Core\Application\Records\RecordValidator;
use Modules\Core\Domain\Apps\AppAbility;
use Modules\Core\Domain\Apps\AppStatus;
use Modules\Core\Domain\Apps\PermissionSubject;
use Modules\Core\Domain\Calendar\CalendarDayType;
use Modules\Core\Domain\Views\ListViewType;
use Modules\Core\Filament\AppResource;
use Modules\Core\Filament\DashboardSettings\Resources\AppSettings\AppSettingsResource;
use Modules\Core\Filament\Portal\PortalPage;
use Modules\Core\Models\AppListView;
use Modules\Core\Models\BusinessApp;
use Modules\Core\Models\RecordVersion;
use Modules\Core\Models\Space;
use Modules\MasterData\Domain\Consumables\StockMovementReason;
use Modules\MasterData\Models\Consumable;
use Modules\MasterData\Models\Machine;
use Modules\MasterData\Models\Partner;
use Modules\Orders\Filament\Resources\Orders\Pages\ViewOrder;
use Modules\Orders\Models\Order;
use Modules\Production\Application\AccidentReports\AccidentReportRules;
use Modules\Production\Application\DailyReports\WorkerChoice;
use Modules\Production\Domain\DailyReports\ProductKey;
use Modules\Production\Filament\Resources\AccidentReports\AccidentReportResource;
use Modules\Production\Filament\Resources\AccidentReports\Pages\EditAccidentReport;
use Modules\Production\Filament\Resources\AccidentReports\Pages\ListAccidentReports;
use Modules\Production\Filament\Resources\AccidentReports\Pages\ViewAccidentReport;
use Modules\Production\Filament\Resources\AccidentReports\QuickEntry\QuickAccidentReport;
use Modules\Production\Filament\Resources\BagSchedules\BagScheduleResource;
use Modules\Production\Filament\Resources\BagSchedules\Board\BagScheduleBoard;
use Modules\Production\Filament\Resources\BagSchedules\Pages\EditBagSchedule;
use Modules\Production\Filament\Resources\BagSchedules\Pages\ListBagSchedules;
use Modules\Production\Filament\Resources\BagSchedules\Pages\ViewBagSchedule;
use Modules\Production\Filament\Resources\DailyReports\DailyReportLayout;
use Modules\Production\Filament\Resources\DailyReports\DailyReportResource;
use Modules\Production\Filament\Resources\DailyReports\Pages\EditDailyReport;
use Modules\Production\Filament\Resources\DailyReports\Pages\ListDailyReports;
use Modules\Production\Filament\Resources\DailyReports\Pages\ViewDailyReport;
use Modules\Production\Filament\Resources\DailyReports\QuickEntry\QuickDailyReport;
use Modules\Production\Http\Controllers\ProductionScheduleScript;
use Modules\Production\Models\AccidentReport;
use Modules\Production\Models\BagSchedule;
use Modules\Production\Models\DailyReport;
use Modules\Sales\Models\Sale;
use PHPUnit\Framework\Assert as PHPUnit;

/** The three production apps, published in a space of 白石封筒 as アプリ設定 would add them (registry sync). */
function publishProductionApps(): void
{
    $resources = [DailyReportResource::class, BagScheduleResource::class, AccidentReportResource::class];
    $codes = [];
    $defaults = [];
    foreach ($resources as $resource) {
        $codes[$resource::appCode()] = $resource::appName();
        $defaults[$resource::appCode()] = $resource::appSettingDefaults();
    }

    app(AppLifecycle::class)->syncWithCode($codes, $defaults);
    $space = Space::query()->firstOrCreate(['panel_id' => 'erp', 'name' => '製造スペース']);
    BusinessApp::query()->whereIn('code', array_keys($codes))->get()
        ->each(function (BusinessApp $app) use ($space): void {
            $app->forceFill(['status' => AppStatus::Published])->save();
            $app->spaces()->syncWithoutDetaching([$space->id]);
        });
}

function productionView(string $code, string $name): string
{
    return (string) AppListView::query()->where('business_app_id', BusinessApp::query()->where('code', $code)->value('id'))->where('name', $name)->value('id');
}

function productionJob(string $product = '長3封筒'): Order
{
    $customer = Partner::query()->firstOrCreate(['name' => '株式会社得意先'], ['short_name' => '得意先', 'is_customer' => true]);

    return Order::query()->create(['customer_id' => $customer->id, 'product_name' => $product, 'quantity' => '10000', 'sales_amount' => 100000,
        'status' => '断裁作業中']);
}

/** Whether the texts appear in the HTML in this order. */
function shownInOrder(string $html, array $texts): bool
{
    $at = 0;
    foreach ($texts as $text) {
        $found = mb_strpos($html, e($text), $at);
        if ($found === false) {
            return false;
        }
        $at = $found + mb_strlen(e($text));
    }

    return true;
}

/** A task entered in the quick-entry panel of 08. 日報入力 (QuickDailyReport) and saved with この内容で登録 / 登録. */
function quickTask(array $values): Testable
{
    $panel = Livewire::test(QuickDailyReport::class, ['open' => true]);
    foreach ([
        'worked_on' => '2026-10-20', 'started_at' => '08:00', 'ended_at' => '17:00', 'break_time' => '01:00', 'produced' => '3000', 'crew' => '2',
        'quality_checks' => ['前', '中', '後'], ...$values,
    ] as $field => $value) {
        $panel->set('data.'.$field, $value);
    }

    return $panel->call('register');
}

/**
 * The quick entry (Core QuickEntry) shows these texts in this order — on its HTML after the updates (Livewire's
 * assertSeeInOrder reads the last HTTP response, the JSON of an update).
 *
 * @param  list<string>  $texts
 */
function quickEntryShows(Testable $entry, array $texts): void
{
    PHPUnit::assertThat(array_map(e(...), $texts), new SeeInOrder($entry->html(true)));
}

beforeEach(function () {
    Filament::setCurrentPanel('erp');
    $this->travelTo(CarbonImmutable::parse('2026-10-21 10:00'));
    publishProductionApps();
    $this->admin = User::factory()->superAdmin()->create(['name' => '管理者']);
    $this->worker = User::factory()->create(['name' => '製造 太郎', 'work_rate' => 1200, 'overtime_rate' => 1500, 'worker_code' => 'W01']);
    $this->machine = Machine::query()->create(['name' => '製袋機1号', 'code' => 'M01', 'machine_rate' => '3000', 'processing_rate' => '0.5']);
    $this->box = Consumable::query()->create(['name' => '段ボール A式', 'kind' => '段ボール', 'unit_price' => '50']);
    $this->box->stockMovements()->create(['moved_on' => '2026-10-01', 'reason' => StockMovementReason::Receipt, 'quantity' => '100']);
});

it('registers the three apps from the code, with 一括削除 off as in their legacy templates', function () {
    expect((new AppDiscovery([base_path('modules')]))->definitions())
        ->toHaveKey('daily-report', '08. 日報入力')
        ->toHaveKey('bag-schedule', '12. 製袋予定管理')
        ->toHaveKey('accident-report', '14. 事故報告管理');

    expect(BusinessApp::query()->whereIn('code', ['daily-report', 'bag-schedule', 'accident-report'])->pluck('bulk_delete_enabled')->unique()->all())->toBe([false]);
});

it('enters a daily report per task in the quick-entry panel: costs it, 残業 as overtime, and keeps the job and the box stock in line', function () {
    $job = productionJob();
    $other = productionJob('角2封筒');
    $this->actingAs($this->admin);

    // step by step: 注番 → 機械名 → 開始 / 終了 / 休憩 (one screen) → 日種別・勤務種別 → 出来上 / 作業人数 / 回数 (one screen) →
    // 品質チェック → ケガ → 確認 (user 2026-12-04)
    Livewire::test(QuickDailyReport::class)
        ->assertSet('open', false)
        ->call('start')
        ->assertSet('open', true)
        ->assertSet('screen', 'order')
        ->assertSee([$job->order_number, '長3封筒'])
        ->set('orderSearch', '角2')
        ->assertDontSee('長3封筒')
        ->set('orderSearch', '')
        ->call('submit')
        ->assertHasErrors(['data.order_id' => 'required'])
        ->assertSet('screen', 'order')
        ->call('choose', 'order_id', (string) $job->id)
        ->assertSet('screen', 'machine')
        ->call('submit')
        ->assertHasErrors(['data.machine_id' => 'required'])
        ->call('choose', 'machine_id', (string) $this->machine->id)
        ->assertSet('screen', 'times')
        ->assertSet('data.started_at', '09:00')
        ->assertSet('data.ended_at', '17:00')
        ->assertSet('data.break_time', '00:00')
        ->assertSeeHtml(['id="sfk-qe-started_at"', 'id="sfk-qe-ended_at"', 'id="sfk-qe-break_time"'])
        // a time chip only sets its field: the three stay on one screen
        ->call('choose', 'started_at', '08:00')
        ->assertSet('screen', 'times')
        ->call('choose', 'break_time', '01:00')
        ->set('data.ended_at', '07:00')
        ->call('submit')
        ->assertHasErrors(['data.ended_at'])
        ->assertSet('screen', 'times')
        ->set('data.ended_at', '17:00')
        ->call('submit')
        ->assertSet('screen', 'types')
        ->assertSet('data.day_type', '平日')
        ->assertSet('data.work_type', '通常')
        ->call('submit')
        ->assertSet('screen', 'output')
        ->assertSeeHtml(['id="sfk-qe-produced"', 'id="sfk-qe-crew"', 'id="sfk-qe-changeover_count"'])
        ->assertSet('data.crew', '1')
        ->call('submit')
        ->assertHasErrors(['data.produced' => 'required'])
        ->set('data.produced', '3000')
        ->call('choose', 'crew', '2')
        ->assertSet('screen', 'output')
        ->call('submit')
        ->assertSet('screen', 'quality')
        ->call('submit')
        ->assertHasErrors(['data.quality_checks' => 'required'])
        ->call('checkAllQuality')
        ->call('submit')
        ->assertSet('screen', 'damage')
        ->assertSet('data.damaged_before', '0')
        ->call('submit')
        ->assertSet('screen', 'review')
        ->tap(fn (Testable $panel) => expect(shownInOrder($panel->html(), ['注番', $job->order_number, '機械名', '製袋機1号', '08:00', '17:00', '01:00', '平日・通常',
            '3,000枚', '2人', '前、中、後', '0枚 / 0枚', '作業時間', '8時間', '作業日', '2026-10-21', '作業者', '管理者', '追加情報を入力', 'この内容で登録']))->toBeTrue())
        // a row of the check opens its step; the tap there comes back to the check (as in every quick entry, StepPanel)
        ->call('goTo', 'output')
        ->assertSet('screen', 'output')
        ->assertSet('fromReview', true)
        ->call('choose', 'crew', '2')
        ->call('submit')
        ->assertSet('screen', 'review')
        // 戻る from a step opened on the check goes back to the check too
        ->call('goTo', 'times')
        ->call('back')
        ->assertSet('screen', 'review')
        // 追加情報を入力: the optional fields, then 登録
        ->call('showDetails')
        ->assertSet('screen', 'details')
        ->set('data.worked_on', '2026-10-20')
        ->set('data.user_id', $this->worker->id)
        ->set('data.cardboard_id', $this->box->id)
        ->set('data.cardboard_used', '10')
        ->set('data.glue_cost', '100')
        ->set('data.gloves', true)
        ->set('data.update_status', true)
        ->set('data.new_status', '製袋作業中')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect(DailyReportResource::getUrl('index', ['created' => DailyReport::query()->max('id')]));

    // 勤務種別 残業: the task is overtime from 開始 to 終了
    quickTask(['user_id' => $this->worker->id, 'order_id' => $job->id, 'machine_id' => $this->machine->id, 'started_at' => '17:30', 'ended_at' => '19:00',
        'break_time' => '00:00', 'produced' => '500', 'work_type' => '残業'])->assertHasNoErrors();

    [$first, $second] = DailyReport::query()->orderBy('id')->get()->all();
    // 8 h: 1,200 × 8 + 3,000 × 8 + 糊代 100 + 段ボール 50 = 33,750; 製造売上 (08) = 8 × 3,000 + 1,200 × 出来上 3,000 = 3,624,000
    expect($first->work_rate)->toBe(1200)
        ->and($first->overtime_rate)->toBe(1500)
        ->and($first->work_hours)->toBe('8.00')
        ->and($first->overtime_hours)->toBeNull()
        ->and($first->internal_cost)->toBe(33750)
        ->and($first->manufacturing_sales)->toBe(3624000)
        ->and($first->machine_rate)->toBe('3000.0000')
        ->and($first->day_type)->toBe('平日')
        ->and($first->work_type)->toBe('通常')
        ->and($first->gloves)->toBeTrue()
        ->and($first->created_by)->toBe($this->admin->id)
        ->and(RecordVersion::query()->where('record_type', $first->getMorphClass())->where('record_id', $first->id)->count())->toBe(1)
        // 残業 1.5 h: 1.5 × 残業単価 1,500 + 機械 3,000 × 1.5 = 6,750; 製造売上 = 1.5 × 3,000 + 1,200 × 500 = 604,500
        ->and($second->work_type)->toBe('残業')
        ->and($second->work_hours)->toBe('0.00')
        ->and($second->overtime_hours)->toBe('1.50')
        ->and($second->internal_cost)->toBe(6750)
        ->and($second->manufacturing_sales)->toBe(604500);

    $job->refresh();
    expect($job->getAttribute('manufactured_quantity'))->toBe('3500.0000')
        ->and($job->internal_cost)->toBe(40500)
        ->and($job->manufacturing_sales)->toBe(4228500)
        ->and($job->status)->toBe('製袋作業中') // ステータスの更新 (BR-PR-06)
        ->and($this->box->stock())->toBe('90.0000'); // 使用数 10 (BR-PR-07)

    Livewire::test(ViewDailyReport::class, ['record' => $first->getRouteKey()])
        ->assertSeeInOrder(['作業日', '2026-10-20', '作業者', '製造 太郎', '製袋機1号', '平日', '通常', '注番情報', $job->order_number, '長3封筒', '作業時間・出来高',
            '08:00', '17:00', '01:00', '3,000', '1,500', '使用資材', '段ボール A式', '90', '10', '品質・ステータス', '前、中、後', '着用', '8時間', '¥33,750'])
        ->assertDontSee(['残業開始時間', '残業終了時間', '休憩時間(残業)']);
    Livewire::test(ViewDailyReport::class, ['record' => $second->getRouteKey()])
        ->assertSeeInOrder(['残業', '17:30', '19:00', '0時間', '¥6,750', '1.5時間']);

    // the edit form: 勤務種別 switched to 通常 costs the times as normal work at once and on save
    Livewire::test(EditDailyReport::class, ['record' => $second->getRouteKey()])
        ->assertDontSee('残業開始時間')
        ->fillForm(['work_type' => '通常'])
        ->assertSee(['1.5時間', '¥6,300'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($second->fresh()?->internal_cost)->toBe(6300)->and($second->fresh()?->overtime_hours)->toBeNull(); // 1.5 h × 4,200

    // saved again with the task moved to another job: nothing is counted twice, the old job is recalculated
    Livewire::test(EditDailyReport::class, ['record' => $first->getRouteKey()])
        ->fillForm(['order_id' => $other->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->box->stock())->toBe('90.0000')
        ->and($job->fresh()->getAttribute('manufactured_quantity'))->toBe('500.0000')
        ->and($job->fresh()->internal_cost)->toBe(6300)
        ->and($other->fresh()->internal_cost)->toBe(33750);

    // deleting the report gives the boxes back and empties the job's totals
    $first->fresh()?->delete();
    expect($this->box->stock())->toBe('100.0000')->and($other->fresh()->manufacturing_sales)->toBe(0);
});

it('keeps the figures of the earlier reports entered with a separate overtime span', function () {
    // as imported: a 通常 task 08:00–17:00 with 残業 17:00–19:30 (the legacy 残業開始 / 残業終了 / 休憩時間(残業))
    $report = DailyReport::query()->create(['worked_on' => '2026-10-01', 'user_id' => $this->worker->id, 'order_id' => productionJob('長3封筒')->id, 'machine_id' => $this->machine->id, 'started_at' => '08:00',
        'ended_at' => '17:00', 'break_time' => '01:00', 'overtime_started_at' => '17:00', 'overtime_ended_at' => '19:30', 'overtime_break' => '00:00',
        'produced' => '100', 'crew' => '1', 'quality_checks' => ['前'], 'damaged_before' => '0', 'damaged_after' => '0']);
    // 1,200 × 8 + 2.5 × 1,500 + 3,000 × 8 = 37,350 (the machine on the 作業時間, as in the legacy formula)
    expect($report->work_type)->toBe('通常')->and($report->overtime_hours)->toBe('2.50')->and($report->internal_cost)->toBe(37350);

    $this->actingAs($this->admin);
    Livewire::test(EditDailyReport::class, ['record' => $report->getRouteKey()])
        ->assertSee(['2.5時間', '¥37,350'])
        ->fillForm(['notes' => '確認済'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($report->fresh()?->overtime_hours)->toBe('2.50')->and($report->fresh()?->internal_cost)->toBe(37350)
        ->and($report->fresh()?->overtime_ended_at)->toBe('19:30');
});

it('requires the inputs of a task (BR-PR-05) and shows the step of the first error', function () {
    $this->actingAs($this->admin);

    Livewire::test(QuickDailyReport::class, ['open' => true])
        ->assertSet('data.started_at', '09:00')
        ->assertSet('data.ended_at', '17:00')
        ->assertSet('data.break_time', '00:00')
        ->assertSet('data.day_type', '平日')
        ->assertSet('data.work_type', '通常')
        ->assertSet('data.crew', '1')
        ->assertSet('data.worked_on', '2026-10-21')
        ->assertSet('data.user_id', $this->admin->id)
        ->set('data.user_id', null)
        ->set('data.crew', '0')
        ->set('data.ended_at', '08:30')
        ->call('register')
        ->assertHasErrors(['data.order_id' => 'required', 'data.machine_id' => 'required', 'data.produced' => 'required', 'data.quality_checks' => 'required', 'data.crew' => 'min',
            'data.ended_at', 'data.user_id' => 'required'])
        ->assertSet('screen', 'order')
        ->tap(fn (Testable $panel) => expect($panel->errors()->first('data.ended_at'))->toBe('終了時間(24H)は開始時間(24H)より後の時刻を入力してください。'));

    expect(DailyReport::query()->count())->toBe(0);

    // the edit form takes no empty 注番 / 機械名 either
    $report = DailyReport::query()->create(['worked_on' => '2026-10-20', 'user_id' => $this->worker->id, 'order_id' => productionJob('長3封筒')->id,
        'machine_id' => $this->machine->id, 'started_at' => '08:00', 'ended_at' => '17:00', 'produced' => '100', 'crew' => '1', 'quality_checks' => ['前'],
        'damaged_before' => '0', 'damaged_after' => '0']);
    Livewire::test(EditDailyReport::class, ['record' => $report->getRouteKey()])
        ->fillForm(['order_id' => null, 'machine_id' => null])
        ->call('save')
        ->assertHasFormErrors(['order_id' => 'required', 'machine_id' => 'required']);
    expect($report->fresh()?->order_id)->not->toBeNull();
});

it('puts the machines of the job at the top of 機械名 once the 注番 is chosen, choosing none', function () {
    $job = productionJob();
    $cutter = Machine::query()->create(['name' => '断裁機', 'code' => 'M02']);
    $press = Machine::query()->create(['name' => 'エキセン(大)', 'code' => 'M03']);
    $bagger = Machine::query()->create(['name' => '3号機', 'code' => 'M04']);
    Machine::query()->create(['name' => 'テープ/HM', 'code' => 'M05']);
    $job->forceFill(['machine_id' => $bagger->id])->save(); // 受注入力 機械 (製袋予定)
    $task = ['worked_on' => '2026-10-20', 'user_id' => $this->worker->id, 'order_id' => $job->id, 'started_at' => '08:00', 'ended_at' => '12:00',
        'break_time' => '00:00', 'produced' => '800', 'crew' => '1', 'quality_checks' => ['前'], 'damaged_before' => '0', 'damaged_after' => '0'];
    DailyReport::query()->create([...$task, 'machine_id' => $press->id]);
    DailyReport::query()->create([...$task, 'machine_id' => $cutter->id]);
    DailyReport::query()->create([...$task, 'machine_id' => $press->id, 'order_id' => productionJob('角2封筒')->id]);
    $this->actingAs($this->admin);

    // latest task's machine first, then the earlier one, then the order's 機械, then the rest newest first
    expect(DailyReportLayout::machinesOfOrder($job->id))->toBe([$cutter->id, $press->id, $bagger->id])
        ->and(array_values(DailyReportLayout::machineOptions($job->id)))->toBe(['断裁機', 'エキセン(大)', '3号機', 'テープ/HM', '製袋機1号'])
        ->and(array_values(DailyReportLayout::machineOptions(null)))->toBe(['テープ/HM', '3号機', 'エキセン(大)', '断裁機', '製袋機1号']);

    Livewire::test(QuickDailyReport::class, ['open' => true])
        ->call('choose', 'order_id', (string) productionJob('角3封筒')->id)
        ->assertSet('screen', 'machine')
        ->assertSet('data.machine_id', null)
        ->call('back')
        ->call('choose', 'order_id', (string) $job->id)
        // the job's latest report fills the entry (user 2026-12-04)
        ->assertSet('data.machine_id', $cutter->id)
        ->tap(fn (Testable $panel) => expect(shownInOrder($panel->html(), ['断裁機', 'エキセン(大)', '3号機', 'テープ/HM', '製袋機1号']))->toBeTrue());

    // the record form's drop-down in the same order
    $choices = fn (array $expected): Closure => fn (Select $field): bool => array_slice(array_values($field->getOptions()), 0, count($expected)) === $expected;
    Livewire::test(EditDailyReport::class, ['record' => DailyReport::query()->value('id')])
        ->assertFormFieldExists('machine_id', 'form', $choices(['断裁機', 'エキセン(大)', '3号機', 'テープ/HM']));
});

it('suggests up to 3 machines from jobs with a similar 品名 while the 注番 has no 日報, choosing none (2026-12-04)', function () {
    $machines = collect(['断裁機', '窓貼機', '製袋2号', 'テープ/HM'])->mapWithKeys(fn (string $name, int $i): array => [$name => Machine::query()->create(['name' => $name, 'code' => 'S'.$i])->id]);
    $task = ['worked_on' => '2026-10-20', 'user_id' => $this->worker->id, 'started_at' => '08:00', 'ended_at' => '12:00', 'break_time' => '00:00',
        'produced' => '800', 'crew' => '1', 'quality_checks' => ['前'], 'damaged_before' => '0', 'damaged_after' => '0'];
    // earlier jobs of the same product, written differently (half-width kana, sizes and order numbers)
    $earlier = [productionJob('奥野製薬工業　長3窓封筒　ﾃｰﾌﾟ付　496123'), productionJob('奥野製薬工業 長3窓封筒 テープ付 501877')];
    foreach ([['窓貼機', 0], ['窓貼機', 1], ['窓貼機', 1], ['断裁機', 0], ['断裁機', 1], ['製袋2号', 0], ['テープ/HM', 0]] as [$machine, $job]) {
        DailyReport::query()->create([...$task, 'order_id' => $earlier[$job]->id, 'machine_id' => $machines[$machine]]);
    }
    expect(ProductKey::of('奥野製薬工業　長3窓封筒　ﾃｰﾌﾟ付　496123'))->toBe('奥野製薬工業長窓封筒テープ付')
        ->and(ProductKey::of('  123 '))->toBeNull();

    $new = productionJob('奥野製薬工業 長３窓封筒 テープ付 512000');
    // most used first; テープ/HM and 製袋2号 were used once each — the latest wins the third place
    expect(DailyReportLayout::suggestedMachines($new->id))->toBe([$machines['窓貼機'], $machines['断裁機'], $machines['テープ/HM']])
        ->and(array_slice(array_values(DailyReportLayout::machineOptions($new->id)), 0, 3))->toBe(['窓貼機', '断裁機', 'テープ/HM'])
        ->and(DailyReportLayout::suggestedMachines(productionJob('全く別の品名')->id))->toBe([])
        // no earlier job with the same key: those sharing the longest start (another office, another note)
        ->and(DailyReportLayout::suggestedMachines(productionJob('奥野製薬工業 長3窓封筒 名古屋営業所（後納）')->id))->toBe([$machines['窓貼機'], $machines['断裁機'], $machines['テープ/HM']])
        // fewer than 6 characters shared: nothing
        ->and(DailyReportLayout::suggestedMachines(productionJob('奥野製薬 角2封筒')->id))->toBe([]);

    $this->actingAs($this->admin);
    Livewire::test(QuickDailyReport::class, ['open' => true])
        ->call('choose', 'order_id', (string) $new->id)
        ->assertSet('screen', 'machine')
        ->assertSet('data.machine_id', null)
        ->tap(fn (Testable $panel) => expect(shownInOrder($panel->html(), ['窓貼機', '断裁機', 'テープ/HM', '製袋2号']))->toBeTrue()
            ->and(substr_count($panel->html(), 'is-suggested'))->toBe(3)
            ->and($panel->html())->not->toContain('候補'));

    // once the 注番 has a 日報, its own machines lead and nothing is marked
    DailyReport::query()->create([...$task, 'order_id' => $new->id, 'machine_id' => $machines['製袋2号']]);
    expect(DailyReportLayout::suggestedMachines($new->id))->toBe([])
        ->and(DailyReportLayout::machinesOfOrder($new->id))->toBe([$machines['製袋2号']]);
});

it('offers the worker\'s most used 開始 / 終了 / 休憩 times, filled up with the usual ones', function () {
    $task = ['user_id' => $this->worker->id, 'order_id' => productionJob()->id, 'machine_id' => $this->machine->id, 'produced' => '100', 'crew' => '1',
        'quality_checks' => ['前'], 'damaged_before' => '0', 'damaged_after' => '0', 'break_time' => '00:50'];
    foreach ([['07:45', '16:15', '2026-10-01'], ['07:45', '16:15', '2026-10-02'], ['07:45', '16:45', '2026-10-03'], ['10:10', '16:45', '2026-10-04']] as [$start, $end, $day]) {
        DailyReport::query()->create([...$task, 'worked_on' => $day, 'started_at' => $start, 'ended_at' => $end]);
    }
    // someone else's times are not offered
    DailyReport::query()->create([...$task, 'user_id' => $this->admin->id, 'worked_on' => '2026-10-05', 'started_at' => '06:00', 'ended_at' => '15:00']);

    // most used first; equal counts: the more recent first; then the usual ones up to four
    expect(QuickDailyReport::usualTimes($this->worker->id))->toBe([
        'started_at' => ['07:45', '10:10', '08:00', '08:30'],
        'ended_at' => ['16:45', '16:15', '12:00', '17:00'],
        'break_time' => ['00:50', '00:00', '00:30', '00:45'],
    ])->and(QuickDailyReport::usualTimes(null))->toBe(QuickDailyReport::TIME_CHOICES);

    // the panel: the worker's times on the 開始 / 終了 / 休憩 screen, read once while it is open
    $this->worker->forceFill(['user_type' => 'super_admin'])->save();
    $this->actingAs($this->worker);
    Livewire::test(QuickDailyReport::class, ['open' => true])
        ->set('data.order_id', productionJob('角2封筒')->id)
        ->set('data.machine_id', $this->machine->id)
        ->call('goTo', 'times')
        ->assertSet('usualTimesOf', $this->worker->id)
        ->assertSeeHtml(["wire:click=\"choose('started_at', '07:45')\"", "wire:click=\"choose('ended_at', '16:45')\"", "wire:click=\"choose('break_time', '00:50')\""])
        ->assertDontSeeHtml("choose('started_at', '06:00')")
        ->call('choose', 'ended_at', '16:45')
        ->assertSet('data.ended_at', '16:45')
        ->assertSet('screen', 'times');
});

it('fills every value from the latest report of the chosen 注番', function () {
    $job = productionJob();
    $other = Machine::query()->create(['name' => '断裁機', 'code' => 'M02']);
    $earlier = ['worked_on' => '2026-10-10', 'user_id' => $this->worker->id, 'order_id' => $job->id, 'machine_id' => $this->machine->id, 'started_at' => '08:00',
        'ended_at' => '17:00', 'break_time' => '01:00', 'produced' => '100', 'crew' => '1', 'quality_checks' => ['前'], 'damaged_before' => '0', 'damaged_after' => '0'];
    DailyReport::query()->create($earlier);
    DailyReport::query()->create([...$earlier, 'worked_on' => '2026-10-20', 'machine_id' => $other->id, 'started_at' => '08:30', 'ended_at' => '16:30',
        'break_time' => '00:45', 'day_type' => '休日', 'produced' => '2500', 'crew' => '3', 'changeover_count' => '2', 'quality_checks' => ['前', '後'],
        'damaged_before' => '1', 'damaged_after' => '2', 'cardboard_id' => $this->box->id, 'cardboard_used' => '4', 'gloves' => true, 'notes' => '前回のメモ',
        'update_status' => true, 'new_status' => '製袋作業中']);
    $this->actingAs($this->admin);

    $panel = Livewire::test(QuickDailyReport::class, ['open' => true])
        ->call('choose', 'order_id', (string) $job->id)
        ->assertSet('screen', 'machine')
        ->assertSet('data.machine_id', $other->id)
        ->assertSet('data.started_at', '08:30')
        ->assertSet('data.ended_at', '16:30')
        ->assertSet('data.break_time', '00:45')
        ->assertSet('data.day_type', '休日')
        ->assertSet('data.produced', '2500')
        ->assertSet('data.crew', '3')
        ->assertSet('data.changeover_count', '2')
        ->assertSet('data.quality_checks', ['前', '後'])
        ->assertSet('data.damaged_before', '1')
        ->assertSet('data.cardboard_id', $this->box->id)
        ->assertSet('data.gloves', true)
        ->assertSet('data.notes', '前回のメモ')
        // the entry's own: today, the signed-in worker, no status update
        ->assertSet('data.worked_on', '2026-10-21')
        ->assertSet('data.user_id', $this->admin->id)
        ->assertSet('data.update_status', false)
        ->assertSet('data.new_status', null);

    // another 注番 without a report: the defaults again
    $panel->call('back')
        ->call('choose', 'order_id', (string) productionJob('角2封筒')->id)
        ->assertSet('data.machine_id', null)
        ->assertSet('data.started_at', '09:00')
        ->assertSet('data.produced', '')
        ->assertSet('data.notes', '');

    // the reports the user may not see fill nothing (employees see only their own)
    $app = BusinessApp::query()->where('code', 'daily-report')->sole();
    $app->permissions()->create(['subject_type' => PermissionSubject::Everyone, AppAbility::View->column() => true, AppAbility::Create->column() => true]);
    $colleague = grantDashboards(User::factory()->create(['name' => '製造 花子']), 'erp');
    $app->spaces->first()?->users()->attach($colleague);
    $this->actingAs($colleague);
    Livewire::test(QuickDailyReport::class, ['open' => true])
        ->call('choose', 'order_id', (string) $job->id)
        ->assertSet('data.machine_id', null)
        ->assertSet('data.produced', '');
});

it('offers no 注番 whose sales are complete or idle for two working days, but finds them all in the search', function () {
    $fresh = productionJob('新規の封筒');
    $sold = productionJob('売上完了の封筒');
    $sold->forceFill(['sold_quantity' => '10000'])->save();
    $friday = productionJob('金曜の封筒');
    $thursday = productionJob('木曜の封筒');
    $resumed = productionJob('再開した封筒');
    expect((float) $sold->fresh()->sales_remaining)->toBe(0.0);

    $task = ['user_id' => $this->worker->id, 'machine_id' => $this->machine->id, 'started_at' => '08:00', 'ended_at' => '12:00', 'produced' => '100',
        'crew' => '1', 'quality_checks' => ['前'], 'damaged_before' => '0', 'damaged_after' => '0'];
    // created at: anyone's 日報 counts
    $report = function (Order $job, string $createdAt) use ($task): void {
        $this->travelTo(CarbonImmutable::parse($createdAt));
        DailyReport::query()->create([...$task, 'order_id' => $job->id, 'worked_on' => substr($createdAt, 0, 10)]);
    };
    $report($friday, '2026-10-23 08:00');
    $report($thursday, '2026-10-22 23:59');
    $report($resumed, '2026-10-15 10:00');
    $report($resumed, '2026-10-23 16:00');
    // Monday 10/26, Saturday a 会社休日: the last working day is Friday — Friday's work keeps its job, Thursday's does not
    app(CompanyCalendar::class)->setDay(CarbonImmutable::parse('2026-10-24'), CalendarDayType::CompanyHoliday);
    $this->travelTo(CarbonImmutable::parse('2026-10-26 10:00'));
    $this->actingAs($this->admin);

    $products = fn (Testable $panel): array => array_column($panel->instance()->orderOptions(), 'product');
    $panel = Livewire::test(QuickDailyReport::class, ['open' => true]);
    expect($products($panel))->toEqualCanonicalizing(['新規の封筒', '金曜の封筒', '再開した封筒']);

    // the search finds every matching 注番, those hidden too
    $panel->set('orderSearch', '封筒');
    expect($products($panel))->toEqualCanonicalizing(['新規の封筒', '売上完了の封筒', '金曜の封筒', '木曜の封筒', '再開した封筒']);
    $panel->set('orderSearch', '木曜')->assertSee('木曜の封筒');

    // Friday a 祝日: Thursday is the last working day
    app(CompanyCalendar::class)->setDay(CarbonImmutable::parse('2026-10-23'), CalendarDayType::NationalHoliday);
    expect($products(Livewire::test(QuickDailyReport::class, ['open' => true])))->toEqualCanonicalizing(['新規の封筒', '金曜の封筒', '木曜の封筒', '再開した封筒']);
});

it('adds records only in the quick-entry panel: 新規 of the list, ?new=1, 再利用 and 新規作成 of the dashboard, then marks the new one', function () {
    $report = DailyReport::query()->create(['worked_on' => '2026-10-20', 'user_id' => $this->worker->id, 'order_id' => productionJob()->id, 'machine_id' => $this->machine->id, 'started_at' => '08:00',
        'ended_at' => '12:00', 'break_time' => '00:00', 'produced' => '800', 'crew' => '1', 'quality_checks' => ['前'], 'damaged_before' => '0', 'damaged_after' => '0']);
    $this->actingAs($this->admin);

    expect(DailyReportResource::hasPage('create'))->toBeFalse()
        ->and(DailyReportResource::newRecordUrl())->toBe(DailyReportResource::getUrl('index', ['new' => 1]))
        ->and(AppResource::createUrlForApp('daily-report', Filament::getPanel('erp')))->toBe(DailyReportResource::getUrl('index', ['new' => 1]));

    // 新規 opens the panel on the list (no page change)
    $list = Livewire::test(ListDailyReports::class)
        ->assertSeeLivewire(QuickDailyReport::class)
        ->assertSeeHtml(AppResource::QUICK_CREATE_EVENT);
    expect($list->instance()->quickCreate()['params'])->toBe(['app' => 'daily-report', 'open' => false, 'duplicate' => null]);
    expect(Livewire::withQueryParams(['new' => '1'])->test(ListDailyReports::class)->instance()->quickCreate()['params']['open'])->toBeTrue();

    // レコードを再利用する: the list with the copy in the panel, at the check
    Livewire::test(ViewDailyReport::class, ['record' => $report->getRouteKey()])
        ->assertActionHasUrl('duplicate', DailyReportResource::getUrl('index', ['new' => 1, 'duplicate' => $report->id]));
    Livewire::test(QuickDailyReport::class, ['open' => true, 'duplicate' => (string) $report->id])
        ->assertSet('screen', 'review')
        ->assertSet('data.worked_on', '2026-10-21')
        ->assertSet('data.user_id', $this->worker->id)
        ->assertSet('data.machine_id', $this->machine->id)
        ->assertSet('data.started_at', '08:00')
        ->assertSet('data.produced', '800')
        ->call('register')
        ->assertHasNoErrors();
    $copy = DailyReport::query()->latest('id')->firstOrFail();
    expect($copy->id)->not->toBe($report->id)->and($copy->worked_on->toDateString())->toBe('2026-10-21')->and($copy->work_hours)->toBe('4.00');

    // after the save the list marks the new record
    Livewire::withQueryParams(['created' => (string) $copy->id])->test(ListDailyReports::class)->assertSeeHtml('sfk-row-created');

    // 新規作成 of the dashboard (one button): 受注入力 for whoever may add to it, else the same panel over the dashboard
    expect(Livewire::test(PortalPage::class)->instance()->createTarget()['label'] ?? null)->toBe('受注入力');
    $app = BusinessApp::query()->where('code', 'daily-report')->sole();
    $app->permissions()->create(['subject_type' => PermissionSubject::Everyone, AppAbility::View->column() => true, AppAbility::Create->column() => true]);
    $employee = grantDashboards($this->worker, 'erp');
    $app->spaces->first()?->users()->attach($employee);
    $this->actingAs($employee);
    $portal = Livewire::test(PortalPage::class)->assertSeeLivewire(QuickDailyReport::class);
    expect($portal->instance()->createTarget())->toBe(['label' => '日報入力', 'url' => DailyReportResource::getUrl('index', ['new' => 1]), 'app' => 'daily-report'])
        ->and($portal->instance()->quickCreateComponents())->toBe(['daily-report' => QuickDailyReport::class]);
});

it('shows employees only their own reports, everyone\'s with 財務分析を表示', function () {
    $colleague = User::factory()->create(['name' => '製造 花子']);
    $task = ['worked_on' => '2026-10-20', 'machine_id' => $this->machine->id, 'started_at' => '08:00', 'ended_at' => '12:00', 'break_time' => '00:00',
        'produced' => '800', 'crew' => '1', 'quality_checks' => ['前'], 'damaged_before' => '0', 'damaged_after' => '0'];
    $mine = DailyReport::query()->create([...$task, 'user_id' => $this->worker->id]);
    $theirs = DailyReport::query()->create([...$task, 'user_id' => $colleague->id]);
    $app = BusinessApp::query()->where('code', 'daily-report')->sole();
    // 編集 / 削除 of the app too (security audit 2026-12-17): the record access rules, not the app's, keep the colleague's report out of reach
    $app->permissions()->create(['subject_type' => PermissionSubject::Everyone, AppAbility::View->column() => true, AppAbility::Create->column() => true,
        AppAbility::Update->column() => true, AppAbility::Delete->column() => true]);
    $employee = grantDashboards($this->worker, 'erp');
    $app->spaces->first()?->users()->attach($employee);
    $this->actingAs($employee);

    Livewire::test(ListDailyReports::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs]);
    $this->get(DailyReportResource::getUrl('view', ['record' => $theirs]))->assertNotFound();
    // the quick-entry panel: 作業者 is the employee
    Livewire::test(QuickDailyReport::class, ['open' => true])->assertSet('data.user_id', $employee->id);

    // its address, インライン編集 with a forged row key, a forged Livewire call of the row's 削除
    expect(DailyReportResource::canEdit($mine))->toBeTrue();
    $this->get(DailyReportResource::getUrl('edit', ['record' => $theirs]))->assertNotFound();
    Livewire::test(ListDailyReports::class)
        ->call('startInlineEdit', (string) $theirs->id)
        ->assertSet('inlineRecordKey', null)
        ->set('inlineRecordKey', (string) $theirs->id)
        ->set('inlineData', ['worked_on' => '2026-10-01', 'started_at' => '06:00'])
        ->call('saveInlineEdit')
        ->call('mountAction', 'delete', [], ['table' => true, 'recordKey' => (string) $theirs->id])
        ->call('callMountedAction');
    expect($theirs->fresh())->not->toBeNull()
        ->and($theirs->fresh()->worked_on->toDateString())->toBe('2026-10-20');

    $employee->forceFill(['show_financial_analysis' => true])->save();
    Livewire::test(ListDailyReports::class)->assertCanSeeTableRecords([$mine, $theirs]);
    $this->get(DailyReportResource::getUrl('view', ['record' => $theirs]))->assertOk();
});

it('shows the daily reports in 日報一覧 and on the job, without the costs for employees', function () {
    $job = productionJob();
    $report = DailyReport::query()->create(['worked_on' => '2026-10-20', 'user_id' => $this->worker->id, 'order_id' => $job->id, 'machine_id' => $this->machine->id,
        'cardboard_id' => $this->box->id, 'cardboard_used' => '5', 'started_at' => '08:00', 'ended_at' => '12:00', 'break_time' => '00:00', 'produced' => '800',
        'crew' => '1', 'quality_checks' => ['前'], 'damaged_before' => '0', 'damaged_after' => '0']);
    $this->actingAs($this->admin);

    Livewire::test(ListDailyReports::class)
        ->assertSee('日報一覧')
        ->assertCanSeeTableRecords([$report])
        ->assertSeeInOrder(['2026-10-20', '製造 太郎', $job->order_number, '長3封筒', '製袋機1号', '段ボール A式', '5', '08:00', '12:00', '800'])
        ->set('listView', 'all')
        ->assertSee(['作業単価', '社内原価', '在庫数更新値', '残業単価'])
        ->sortTable('labor_cost')
        ->sortTable('per_person')
        ->sortTable('cardboard_stock')
        ->sortTable('order_id')
        ->sortTable('user_id');

    // インライン編集: a changed time costs the task again
    Livewire::test(ListDailyReports::class)
        ->call('startInlineEdit', (string) $report->getKey())
        ->set('inlineData.ended_at', '13:00')
        ->set('inlineData.gloves', true)
        ->callTableAction('inlineSave', $report)
        ->assertHasNoErrors();
    expect($report->fresh()?->work_hours)->toBe('5.00')->and($report->fresh()?->internal_cost)->toBe(21050)->and($report->fresh()?->gloves)->toBeTrue();

    // レコードを再利用する: the same task for today
    Livewire::test(QuickDailyReport::class, ['open' => true, 'duplicate' => (string) $report->id])
        ->assertSet('data.worked_on', '2026-10-21')
        ->assertSet('data.user_id', $this->worker->id)
        ->assertSet('data.machine_id', $this->machine->id)
        ->assertSet('data.produced', '800')
        ->call('register')
        ->assertHasNoErrors();
    expect(DailyReport::query()->latest('id')->first()?->internal_cost)->toBe(21050);
    DailyReport::query()->latest('id')->first()?->delete();

    Livewire::test(ViewOrder::class, ['record' => $job->getRouteKey()])
        ->assertSeeInOrder(['日報一覧', '2026-10-20', '製造 太郎', '製袋機1号', '08:00', '13:00', '800', '5', '¥21,050']);

    $app = BusinessApp::query()->where('code', 'daily-report')->sole();
    $app->permissions()->create(['subject_type' => PermissionSubject::Everyone, AppAbility::View->column() => true, AppAbility::Create->column() => true]);
    $employee = grantDashboards($this->worker, 'erp');
    $app->spaces->first()?->users()->attach($employee);
    $this->actingAs($employee);

    $this->get(DailyReportResource::getUrl('view', ['record' => $report]))->assertOk()->assertSee(['製袋機1号', '作業時間'])->assertDontSee('社内原価')
        ->assertDontSee('¥21,050');
    Livewire::test(ListDailyReports::class)->set('listView', 'all')->assertSee('作業時間')->assertDontSee('作業単価');
});

/** The lines of the 製袋予定表 the tests use (machines of 03 by their 機械コード) and a sale of the job in 06. 売上入力. */
function boardLines(): array
{
    return [
        'K00001' => Machine::query()->create(['name' => '1号機', 'code' => 'K00001']),
        'K00002' => Machine::query()->create(['name' => '2号機', 'code' => 'K00002']),
        'K00006' => Machine::query()->create(['name' => '6号機(工場長要相談)', 'code' => 'K00006']),
    ];
}

function jobSale(Order $job, array $attributes = []): Sale
{
    $sale = Sale::query()->create(['customer_id' => $job->customer_id, 'sold_on' => '2026-10-20', 'delivery_due_on' => '2026-10-20', 'order_id' => $job->id,
        'product_name' => '長3封筒 クラフト', 'quantity' => '5000', 'amount' => 50000, ...$attributes]);
    $sale->assignees()->attach(User::factory()->create(['name' => '営業 花子']));

    return $sale;
}

it('shows 12. 製袋予定管理 as the 製袋予定表 board of production-schedule.js', function () {
    boardLines();
    $this->actingAs($this->admin);

    // the board is the app's one screen: no 一覧 tabs, no 絞り込む, no 新規 / create page; ⚙ in its place with アプリの権限 only
    $printView = productionView('bag-schedule', '帳票出力用(テスト)');
    Livewire::withQueryParams(['view' => $printView])->test(ListBagSchedules::class)
        ->assertSeeLivewire('production.bag-schedule-board')
        ->assertDontSeeHtml(['sfk-app-tabs', 'sfk-app-filter-button', 'sfk-app-list-bar', 'sfk-app-new'])
        ->assertSeeHtml('title="アプリの設定"')
        ->assertSee('アプリの権限')
        ->assertDontSee(['この一覧の設定を開く', 'その他の設定', '帳票出力']);
    expect(BagScheduleResource::hasPage('create'))->toBeFalse()
        ->and(BagScheduleResource::newRecordUrl())->toBeNull()
        ->and(Livewire::test(ListBagSchedules::class)->instance()->appChrome()['settings_menu'])
        ->toBe([['label' => 'アプリの権限', 'url' => AppSettingsResource::getUrl('edit', ['record' => BusinessApp::query()->where('code', 'bag-schedule')->sole()])]]);
    $this->get('/erp/bag-schedules/create')->assertNotFound();
    $this->get('/erp/daily-reports/create')->assertNotFound(); // (08 has no create page either)
    // the views are kept (the board first); the Gantt views are gone
    $views = AppListView::query()->where('business_app_id', BusinessApp::query()->where('code', 'bag-schedule')->value('id'))->orderBy('sort_order')->get();
    expect($views->pluck('name')->all())->toBe(['製袋予定表', '帳票出力用(テスト)'])
        ->and($views->first()?->type)->toBe(ListViewType::Custom)
        ->and($views->first()?->custom_view)->toBe('board');

    // the script of the board, its lines (machines of 03 by 機械コード, in the board's order) and the user's rights
    Livewire::test(BagScheduleBoard::class)
        ->assertViewHas('script', ProductionScheduleScript::url())
        ->assertSee(['window.ProductionSchedule.mount(', 'adapters.livewire($wire)'], false)
        ->assertViewHas('options', fn (array $options): bool => array_column($options['lines'], 'key') === ['K00001', 'K00002', 'K00006']
            && $options['lines'][2]['requiresManagerCheck'] === true && $options['lines'][2]['managerCheckMessage'] === '予定を入れる際は必ず工場長に相談して下さい'
            && ! isset($options['lines'][0]['machine'])
            && $options['permissions'] === ['canCreate' => true, 'canEdit' => true, 'canDelete' => true]
            && $options['urlParams'] === ['date' => 'date', 'view' => 'span']);

    // the script itself: the board as it was, its data from the server, no word of the legacy system
    $script = $this->get(ProductionScheduleScript::url())->assertOk()->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
    expect($script->getContent())->toContain('製袋予定表', 'コピーしますか、移動しますか？', '06. 売上入力', 'scheduleItems', 'scheduleCopy')
        ->and(mb_strtolower((string) $script->getContent()))->not->toContain('kin'.'tone')
        // on the page itself: no masthead, backdrop or footer
        ->and($script->getContent())->not->toContain('ps-masthead', 'radial-gradient', '工場長確認済みデータをもとに自動生成', 'Bag & Envelope Production Schedule');
});

it('adds, edits, moves, copies and deletes schedules on the board, a 注番 filled from 06. 売上入力', function () {
    $lines = boardLines();
    $job = productionJob();
    jobSale($job);
    jobSale($job, ['kind' => 'マイナス処理', 'quantity' => '-100']); // a credit is not the job's latest sale
    $legacy = BagSchedule::query()->create(['starts_at' => '2026-10-23 08:00', 'ends_at' => '2026-10-23 12:00', 'machine_id' => $lines['K00002']->id,
        'usage_status' => '使用中', 'entry_mode' => 'フリー入力', 'free_product_name' => '試作封筒', 'copies' => '300', 'notes' => 'X6767　トッパン']);
    app(CompanyCalendar::class)->setDay(CarbonImmutable::parse('2026-10-12'), CalendarDayType::NationalHoliday);
    $this->actingAs($this->admin);
    $board = Livewire::test(BagScheduleBoard::class)->instance();

    // 注番: 担当者 / 品名 / 部数 of the latest sale (not the credit)
    expect($board->scheduleLookup($job->order_number))->toBe(['ok' => true, 'match' => ['personInitial' => '営業 花子', 'productName' => '長3封筒 クラフト', 'quantity' => '5,000']])
        ->and($board->scheduleLookup('sfk-0009999'))->toBe(['ok' => true, 'match' => null])
        ->and($board->scheduleLookup('123'))->toBe(['ok' => false, 'error' => '注番は数字のみで入力してください。']);

    // 予定を追加: with a 注番 the server takes 担当者 / 品名 / 部数 from 06 itself; without one they are typed
    $added = $board->scheduleCreate(['date' => '2026-10-21', 'line' => 'K00001', 'orderNumber' => $job->order_number, 'personInitial' => 'X', 'productName' => '別の品名',
        'quantity' => '1', 'notes' => ['ハート', ' 198×293 ', '']]);
    expect($added['ok'])->toBeTrue()
        ->and($added['item'])->toMatchArray(['date' => '2026-10-21', 'line' => 'K00001', 'personInitial' => '営業 花子', 'orderNumber' => $job->order_number,
            'productName' => '長3封筒 クラフト', 'quantity' => '5,000', 'notes' => ['ハート', '198×293'], 'highlightColor' => null]);
    $manual = $board->scheduleCreate(['date' => '2026-10-22', 'line' => 'K00002', 'orderNumber' => '', 'personInitial' => 'M', 'productName' => 'テスト封筒', 'quantity' => '1,000', 'notes' => []]);
    expect($manual['item'])->toMatchArray(['orderNumber' => '', 'personInitial' => 'M', 'productName' => 'テスト封筒', 'quantity' => '1,000']);

    $schedule = BagSchedule::query()->findOrFail((int) $added['item']['id']);
    expect($schedule->order_id)->toBe($job->id)
        ->and($schedule->entry_mode)->toBe('受注から注番を取得')
        ->and($schedule->copies)->toBe('5000.0000')
        ->and($schedule->notes)->toBe("ハート\n198×293")
        ->and($schedule->created_by)->toBe($this->admin->id)
        ->and(RecordVersion::query()->where('record_type', $schedule->getMorphClass())->where('record_id', $schedule->id)->count())->toBe(1)
        ->and(BagSchedule::query()->findOrFail((int) $manual['item']['id'])->entry_mode)->toBe('フリー入力');

    // the board's rules
    $item = ['date' => '2026-10-21', 'line' => 'K00001', 'orderNumber' => '', 'personInitial' => '', 'productName' => '封筒', 'quantity' => '10', 'notes' => []];
    foreach ([
        '注番が未入力の場合は品名を入力してください' => ['productName' => ''],
        '注番が未入力の場合は部数を入力してください' => ['quantity' => ''],
        '部数は数字で入力してください' => ['quantity' => '千枚'],
        'そのラインは存在しません。' => ['line' => 'K99999'],
        '日付の形式が正しくありません。2026-01-31 のように年-月-日で指定してください。' => ['date' => '2026-02-30'],
        '注番は数字のみ、7桁以内で入力してください' => ['orderNumber' => '12345678'],
        '注番「sfk-0009999」に一致するレコードが06. 売上入力に見つかりません。' => ['orderNumber' => 'sfk-0009999'],
        '備考は10件までです' => ['notes' => array_fill(0, 11, '注')],
        '備考は1件40文字以内で入力してください' => ['notes' => [str_repeat('長', 41)]],
        '担当者は40文字以内で入力してください' => ['personInitial' => str_repeat('担', 41)],
        '品名は120文字以内で入力してください' => ['productName' => str_repeat('品', 121)],
    ] as $message => $change) {
        expect($board->scheduleCreate([...$item, ...$change]))->toBe(['ok' => false, 'error' => $message]);
    }

    // the days of the board: the legacy schedule on the day of its 開始日時, with its free 品名 and its 備考 as one note
    $week = $board->scheduleItems('2026-10-19', '2026-10-25');
    expect(array_column($week['items'], 'productName'))->toBe(['長3封筒 クラフト', 'テスト封筒', '試作封筒'])
        ->and($week['items'][2])->toMatchArray(['id' => (string) $legacy->id, 'date' => '2026-10-23', 'line' => 'K00002', 'quantity' => '300', 'notes' => ['X6767　トッパン']])
        ->and($board->scheduleItems('2026-10-26', '2026-10-31')['items'])->toBe([])
        ->and($board->scheduleItems('2026-01-01', '2026-12-31'))->toBe(['ok' => false, 'error' => '日付の形式が正しくありません。2026-01-31 のように年-月-日で指定してください。'])
        // the 会社カレンダー's marked days (the board closes Sundays itself)
        ->and($board->scheduleCalendar('2026-10-01', '2026-10-31'))->toBe(['ok' => true, 'days' => ['2026-10-12' => 'NATIONAL_HOLIDAY']]);

    // 変更を保存, a move to another day and line, ハイライト
    $id = $added['item']['id'];
    expect($board->scheduleUpdate($id, ['date' => '2026-10-24', 'line' => 'K00002'])['item'])->toMatchArray(['date' => '2026-10-24', 'line' => 'K00002', 'productName' => '長3封筒 クラフト'])
        ->and($board->scheduleUpdate($id, ['highlightColor' => 'rose'])['item']['highlightColor'])->toBe('rose')
        ->and($board->scheduleUpdate($id, ['highlightColor' => 'pink']))->toBe(['ok' => false, 'error' => '無効な色です。'])
        ->and($board->scheduleUpdate((string) $legacy->id, ['date' => '2026-10-23', 'line' => 'K00002', 'orderNumber' => '', 'personInitial' => '', 'productName' => '試作封筒 改',
            'quantity' => '300', 'notes' => ['X6767']])['item'])->toMatchArray(['productName' => '試作封筒 改', 'notes' => ['X6767']])
        ->and($legacy->fresh()?->starts_at?->format('H:i'))->toBe('08:00'); // the legacy times stay

    // コピー: the same schedule, highlight and all, on another day and line
    $copy = $board->scheduleCopy($id, '2026-10-26', 'K00001');
    expect($copy['item'])->toMatchArray(['date' => '2026-10-26', 'line' => 'K00001', 'orderNumber' => $job->order_number, 'personInitial' => '営業 花子',
        'quantity' => '5,000', 'highlightColor' => 'rose', 'notes' => ['ハート', '198×293']])
        ->and($copy['item']['id'])->not->toBe($id);

    // 削除, then it is gone
    expect($board->scheduleRemove($copy['item']['id']))->toBe(['ok' => true])
        ->and($board->scheduleRemove($copy['item']['id']))->toBe(['ok' => false, 'error' => 'この予定は既に存在しません。'])
        ->and($board->scheduleUpdate('abc', ['date' => '2026-10-24']))->toBe(['ok' => false, 'error' => 'この予定は既に存在しません。']);
});

it('lets the board change only what the app allows the user', function () {
    $lines = boardLines();
    $schedule = BagSchedule::query()->create(['scheduled_on' => '2026-10-21', 'machine_id' => $lines['K00001']->id, 'product_name' => '封筒', 'copies' => '10']);
    $app = BusinessApp::query()->where('code', 'bag-schedule')->sole();
    $app->permissions()->create(['subject_type' => PermissionSubject::Everyone, AppAbility::View->column() => true]);
    $employee = grantDashboards($this->worker, 'erp');
    $app->spaces->first()?->users()->attach($employee);
    $this->actingAs($employee);

    $component = Livewire::test(BagScheduleBoard::class)
        ->assertViewHas('options', fn (array $options): bool => $options['permissions'] === ['canCreate' => false, 'canEdit' => false, 'canDelete' => false]);
    $board = $component->instance();
    $denied = ['ok' => false, 'error' => 'この操作を行う権限がありません。'];

    expect($board->scheduleItems('2026-10-19', '2026-10-25')['items'])->toHaveCount(1)
        ->and($board->scheduleCreate(['date' => '2026-10-21', 'line' => 'K00001', 'productName' => '封筒', 'quantity' => '1']))->toBe($denied)
        ->and($board->scheduleUpdate((string) $schedule->id, ['date' => '2026-10-22']))->toBe($denied)
        ->and($board->scheduleCopy((string) $schedule->id, '2026-10-22', 'K00001'))->toBe($denied)
        ->and($board->scheduleRemove((string) $schedule->id))->toBe($denied)
        ->and($board->scheduleLookup('sfk-0000001'))->toBe($denied)
        ->and($schedule->fresh()?->scheduled_on?->toDateString())->toBe('2026-10-21');
});

it('edits a schedule in the form as the board does', function () {
    $lines = boardLines();
    $job = productionJob();
    jobSale($job);
    $unsold = productionJob('角2封筒');
    $schedule = BagSchedule::query()->create(['scheduled_on' => '2026-10-21', 'machine_id' => $lines['K00002']->id, 'product_name' => 'テスト封筒', 'copies' => '10']);
    $this->actingAs($this->admin);

    // 注番 chosen: 担当者 / 品名 / 部数 of 06. 売上入力 are shown and saved
    Livewire::test(EditBagSchedule::class, ['record' => $schedule->getRouteKey()])
        ->fillForm(['machine_id' => $lines['K00001']->id, 'order_id' => $job->id, 'highlight_color' => 'green', 'notes' => "急ぎ\n\nハート"])
        ->assertSchemaStateSet(['person_initial' => '営業 花子', 'product_name' => '長3封筒 クラフト', 'copies' => '5000.0000'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($schedule->fresh()?->only(['order_id', 'person_initial', 'product_name', 'copies', 'notes', 'highlight_color', 'entry_mode']))->toBe([
        'order_id' => $job->id, 'person_initial' => '営業 花子', 'product_name' => '長3封筒 クラフト', 'copies' => '5000.0000', 'notes' => "急ぎ\nハート",
        'highlight_color' => 'green', 'entry_mode' => '受注から注番を取得']);

    Livewire::test(ViewBagSchedule::class, ['record' => $schedule->getRouteKey()])
        ->assertSeeInOrder(['日付', '2026-10-21', '機械名', '1号機', 'ハイライト', '緑', '注番', $job->order_number, '担当者', '営業 花子', '部数', '5,000', '品名', '長3封筒 クラフト',
            '備考', '急ぎ、ハート'])
        ->assertDontSee('レコードを再利用する'); // no create page: nothing to copy into

    // a job with no sale is not saved; without a 注番, 品名 and 部数 are required
    Livewire::test(EditBagSchedule::class, ['record' => $schedule->getRouteKey()])
        ->fillForm(['order_id' => $unsold->id])
        ->call('save')
        ->assertHasErrors(['data.order_id']);
    Livewire::test(EditBagSchedule::class, ['record' => $schedule->getRouteKey()])
        ->fillForm(['order_id' => null, 'product_name' => '', 'copies' => null, 'notes' => implode("\n", array_fill(0, 11, '注'))])
        ->call('save')
        ->assertHasFormErrors(['product_name' => 'required', 'copies' => 'required', 'notes']);
    expect($schedule->fresh()?->order_id)->toBe($job->id);

    // a schedule of the legacy app: its free 品名 in the form, its times kept
    $legacy = BagSchedule::query()->create(['starts_at' => '2026-10-23 08:00', 'ends_at' => '2026-10-23 12:00', 'machine_id' => $lines['K00002']->id, 'usage_status' => '完了',
        'free_product_name' => '試作封筒', 'copies' => '300']);
    Livewire::test(EditBagSchedule::class, ['record' => $legacy->getRouteKey()])
        ->assertSchemaStateSet(['scheduled_on' => '2026-10-23', 'product_name' => '試作封筒'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($legacy->fresh()?->only(['product_name', 'usage_status']))->toBe(['product_name' => '試作封筒', 'usage_status' => '完了']);
});

it('reports an incident with its damage in the quick entry (user, 2026-11-09)', function () {
    $job = productionJob();
    $sales = User::factory()->create(['name' => '営業 花子']);
    $this->actingAs($this->admin);

    $entry = Livewire::test(QuickAccidentReport::class, ['open' => true])
        ->assertSee('事故報告を追加')
        ->assertSet('screen', 'occurred')
        ->assertSet('data.occurred_on', '2026-10-21')
        ->assertSet('data.reporter_id', $this->admin->id)
        ->set('data.occurred_on', '2026-10-20')
        ->call('next')
        ->assertSet('screen', 'reporter')
        // a tap moves on
        ->call('choose', 'reporter_id', (string) $this->worker->id)
        ->assertSet('screen', 'order')
        ->set('search', '長3')
        ->assertSee($job->order_number)
        ->call('choose', 'order_id', (string) $job->id)
        ->assertSet('screen', 'quantity')
        ->set('data.quantity', '200')
        ->call('next')
        // 担当機械 is required: 次へ stays
        ->assertSet('screen', 'machine')
        ->call('next')
        ->assertHasErrors(['data.machine_id' => 'required'])
        ->assertSet('screen', 'machine')
        ->call('choose', 'machine_id', (string) $this->machine->id)
        ->assertSet('screen', 'makers')
        ->set('data.maker1_id', (string) $this->worker->id)
        ->call('next')
        ->set('data.sales_users', [(string) $sales->id])
        ->call('next')
        ->set('data.description', '糊がはみ出した')
        ->call('next')
        ->set('data.cause', '糊量の設定ミス')
        ->call('next')
        ->call('next')
        ->call('next')
        ->assertSet('screen', 'damages')
        // 損害: a card per row, its 小計 and the 合計損害額 as they are typed; an empty row goes
        ->call('addDamage')
        ->call('addDamage')
        ->call('addDamage')
        ->set('data.damages.0.item', '紙')
        ->set('data.damages.0.sheets', '200')
        ->set('data.damages.0.cost', '12.5')
        ->set('data.damages.0.quantity', '200')
        ->set('data.damages.1.item', '印刷')
        ->set('data.damages.1.cost', '3000')
        ->set('data.damages.1.quantity', '1')
        ->tap(fn (Testable $entry) => quickEntryShows($entry, ['合計損害額', '¥5,500', '損害 1', '紙', '¥2,500', '損害 2', '印刷', '¥3,000', '損害 3']))
        ->call('removeDamage', 2)
        ->assertDontSee('損害 3')
        ->call('next')
        ->assertSet('screen', 'review')
        ->tap(fn (Testable $entry) => quickEntryShows($entry, ['事故発生日', '2026-10-20', '報告者氏名', '製造 太郎', '注番', $job->order_number, '数量', '200', '担当機械',
            '製袋機1号', '営業関係者', '営業 花子', '損害', '紙', '¥2,500', '印刷', '¥3,000', '合計損害額', '¥5,500']))
        // an answer corrected from the check: 次へ comes back to it
        ->call('goTo', 'quantity')
        ->assertSet('screen', 'quantity')
        ->set('data.quantity', '250')
        ->call('next')
        ->assertSet('screen', 'review')
        ->call('register');

    $report = AccidentReport::query()->sole();
    $entry->assertRedirect(AccidentReportResource::getUrl('view', ['record' => $report]));
    expect($report->total_damage)->toBe(5500)
        ->and((string) $report->quantity)->toBe('250.0000')
        ->and($report->reporter_id)->toBe($this->worker->id)
        ->and($report->maker1_id)->toBe($this->worker->id)
        ->and($report->salesUsers->pluck('name')->all())->toBe(['営業 花子'])
        ->and($report->damages->pluck('item')->all())->toBe(['紙', '印刷'])
        ->and($report->created_by)->toBe($this->admin->id)
        ->and(RecordVersion::query()->where('record_type', $report->getMorphClass())->where('record_id', $report->id)->count())->toBe(1);

    Livewire::test(ViewAccidentReport::class, ['record' => $report->getRouteKey()])
        ->assertSeeInOrder(['事故発生日', '2026-10-20', '報告者氏名', '製造 太郎', '注番', $job->order_number, '得意先名', '株式会社得意先', '品名', '長3封筒',
            '担当機械', '製袋機1号', '営業関係者', '営業 花子', '糊がはみ出した', '損害', '紙', '¥2,500', '印刷', '¥3,000', '合計損害額', '¥5,500']);

    Livewire::test(ListAccidentReports::class)
        ->assertSee('事故報告一覧')
        ->assertCanSeeTableRecords([$report])
        ->sortTable('customer')
        ->sortTable('total_damage');

    // 新規 opens the quick entry (no create page); レコードを再利用する starts on the check with the rows
    expect(AccidentReportResource::hasPage('create'))->toBeFalse()
        ->and(AccidentReportResource::newRecordUrl())->toBe(AccidentReportResource::getUrl('index', ['new' => 1]));
    Livewire::test(QuickAccidentReport::class, ['open' => true, 'duplicate' => (string) $report->id])
        ->assertSet('screen', 'review')
        ->assertSet('data.damages.1.cost', '3000')
        ->assertSet('data.sales_users', [(string) $sales->id])
        ->assertSee('¥5,500');
});

it('notifies the administrators and 営業関係者 of a new incident', function () {
    $job = productionJob();
    $sales = User::factory()->create(['name' => '営業 花子']);
    $outsider = User::factory()->create(['name' => '他部署']);
    $manager = User::factory()->admin()->create(['name' => '工場長']);
    openAppTo('accident-report', $sales);
    $this->actingAs($this->admin);

    Livewire::test(QuickAccidentReport::class, ['open' => true])
        ->set('data.occurred_on', '2026-10-20')
        ->set('data.reporter_id', $this->worker->id)
        ->set('data.order_id', $job->id)
        ->set('data.machine_id', $this->machine->id)
        ->set('data.sales_users', [(string) $sales->id, (string) $outsider->id])
        ->set('data.description', '糊がはみ出した')
        ->call('register')
        ->assertHasNoErrors();

    $report = AccidentReport::query()->sole();
    $notice = $sales->notifications()->sole();
    expect($notice->data['title'])->toBe(AccidentReportResource::displayName().': '.AccidentReportResource::titleOf($report))
        ->and($notice->data['body'])->toBe('事故発生日: 2026-10-20 / 報告者: 製造 太郎 / 長3封筒')
        ->and($manager->notifications()->count())->toBe(1)
        // the writer knows; who may not open the app is not told
        ->and($this->admin->notifications()->count())->toBe(0)
        ->and($outsider->notifications()->count())->toBe(0);
});

it('requires what a report says, two different 製造者 and complete 損害 rows, and no future date (user, 2026-11-09)', function () {
    $rules = new AccidentReportRules;
    $errors = fn (array $data): array => RecordValidator::errors($rules, $data, null);
    $maker = User::factory()->create(['name' => '製造 次郎']);
    $report = ['occurred_on' => '2026-10-20', 'reporter_id' => $this->worker->id, 'machine_id' => $this->machine->id, 'description' => '糊がはみ出した'];

    expect($errors($report))->toBe([])
        ->and(array_keys($errors(['occurred_on' => null, 'reporter_id' => null, 'machine_id' => null, 'description' => ''])))
        ->toEqualCanonicalizing(['occurred_on', 'reporter_id', 'machine_id', 'description'])
        ->and($errors([...$report, 'occurred_on' => '2026-10-22'])['occurred_on'])->toBe(['事故発生日に未来の日付は入力できません。'])
        ->and($errors([...$report, 'quantity' => '-1']))->toHaveKey('quantity')
        // 製造者2 only with 製造者1, and someone else
        ->and($errors([...$report, 'maker2_id' => $maker->id])['maker1_id'])->toBe(['製造者2を入力するときは製造者1も入力してください。'])
        ->and($errors([...$report, 'maker1_id' => (string) $maker->id, 'maker2_id' => $maker->id])['maker2_id'])->toBe(['製造者2には製造者1と別の人を選んでください。'])
        ->and($errors([...$report, 'maker1_id' => $this->worker->id, 'maker2_id' => $maker->id]))->toBe([])
        ->and($errors([...$report, 'sales_users' => [$maker->id, (string) $maker->id]]))->toHaveKey('sales_users.0');

    // 損害: a figure makes 項目, 原価 and 数量 required; the legacy preset row (項目 only) is fine; no figure below 0
    $damage = $errors([...$report, 'damages' => ['x' => ['item' => null, 'sheets' => null, 'cost' => '12.5', 'quantity' => null], 'y' => ['item' => '紙'],
        'z' => ['item' => '印刷', 'sheets' => '-5', 'cost' => '10', 'quantity' => '2']]]);
    expect(array_keys($damage))->toEqualCanonicalizing(['damages.x.item', 'damages.x.quantity', 'damages.z.sheets'])
        ->and($damage['damages.x.item'])->toBe(['枚数・原価・数量を入力した損害は項目を選んでください。']);

    // the quick entry: 事故内容 is asked for
    $this->actingAs($this->admin);
    Livewire::test(QuickAccidentReport::class, ['open' => true])
        ->set('data.machine_id', $this->machine->id)
        ->call('goTo', 'description')
        ->call('next')
        ->assertHasErrors(['data.description' => 'required'])
        ->assertSet('screen', 'description');

    // a legacy record (preset 紙 / 印刷 rows without figures) still saves; the same rules on its edit page
    $legacy = AccidentReport::query()->create($report);
    $legacy->damages()->createMany([['sort' => 1, 'item' => '紙'], ['sort' => 2, 'item' => '印刷']]);
    Livewire::test(EditAccidentReport::class, ['record' => $legacy->getRouteKey()])
        ->fillForm(['notes' => '確認済'])
        ->call('save')
        ->assertHasNoErrors();
    expect($legacy->fresh()?->notes)->toBe('確認済');
    Livewire::test(EditAccidentReport::class, ['record' => $legacy->getRouteKey()])
        ->fillForm(['maker1_id' => $maker->id, 'maker2_id' => $maker->id, 'description' => ''])
        ->call('save')
        ->assertHasErrors(['data.maker2_id', 'data.description']);
    expect($legacy->fresh()?->maker2_id)->toBeNull();
});

it('files a 日報 only for oneself, unless the user may name anyone (user 2026-12-17, security audit SEC-003)', function () {
    $job = productionJob();
    $colleague = User::factory()->create(['name' => '製造 花子']);
    $app = BusinessApp::query()->where('code', 'daily-report')->sole();
    $app->permissions()->create(['subject_type' => PermissionSubject::Everyone, AppAbility::View->column() => true, AppAbility::Create->column() => true,
        AppAbility::Update->column() => true]);
    $employee = grantDashboards($this->worker, 'erp');
    $app->spaces->first()?->users()->attach($employee);
    openAppTo('order-entry', $employee); // the 注番 must be a 受注 the employee may see
    $this->actingAs($employee);
    $task = ['order_id' => $job->id, 'machine_id' => $this->machine->id];

    // the quick entry does not ask 作業者; a forged one is not taken — the report is the employee's
    expect(Livewire::test(QuickDailyReport::class, ['open' => true])->instance()->editable('user_id'))->toBeFalse();
    quickTask([...$task, 'user_id' => $colleague->id])->assertHasNoErrors();
    $report = DailyReport::query()->latest('id')->firstOrFail();
    expect($report->user_id)->toBe($employee->id)
        ->and(DailyReport::query()->where('user_id', $colleague->id)->exists())->toBeFalse();

    // the edit page shows 作業者 without letting it change; a forged value is not saved
    Livewire::test(EditDailyReport::class, ['record' => $report->getRouteKey()])
        ->assertFormFieldDisabled('user_id')
        ->fillForm(['user_id' => $colleague->id])
        ->call('save');
    expect($report->fresh()->user_id)->toBe($employee->id);

    // any other way of saving one for someone else is refused (DailyReport::saving)
    expect(fn () => $report->fresh()->forceFill(['user_id' => $colleague->id])->save())->toThrow(ValidationException::class, WorkerChoice::NOT_ALLOWED)
        ->and(fn () => DailyReport::query()->create([...$task, 'worked_on' => '2026-10-20', 'user_id' => $colleague->id, 'started_at' => '08:00', 'ended_at' => '12:00']))
        ->toThrow(ValidationException::class);
    expect($report->fresh()->user_id)->toBe($employee->id);

    // with 財務分析を表示, or as the app's administrator: anyone
    $employee->forceFill(['show_financial_analysis' => true])->save();
    expect(Livewire::test(QuickDailyReport::class, ['open' => true])->instance()->editable('user_id'))->toBeTrue();
    quickTask([...$task, 'user_id' => $colleague->id])->assertHasNoErrors();
    expect(DailyReport::query()->where('user_id', $colleague->id)->count())->toBe(1);
    $this->actingAs($this->admin);
    expect(WorkerChoice::choosesAnyone($this->admin))->toBeTrue();
    Livewire::test(EditDailyReport::class, ['record' => $report->getRouteKey()])->assertFormFieldEnabled('user_id');
});
