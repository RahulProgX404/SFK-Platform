<?php

declare(strict_types=1);

namespace Modules\Production\Filament\Resources\DailyReports\QuickEntry;

use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Modules\Core\Application\Calendar\CompanyCalendar;
use Modules\Core\Application\History\RecordHistory;
use Modules\Core\Application\Search\SearchQuery;
use Modules\Core\Domain\People\EmploymentStatus;
use Modules\Core\Filament\QuickEntry\StepPanel;
use Modules\Core\Filament\Support\Done;
use Modules\Core\Filament\Support\VisibleChoice;
use Modules\MasterData\Domain\Consumables\ConsumableKind;
use Modules\MasterData\Models\Consumable;
use Modules\MasterData\Models\Machine;
use Modules\Orders\Domain\Orders\OrderChoices;
use Modules\Orders\Filament\Resources\Orders\OrderResource;
use Modules\Orders\Models\Order;
use Modules\Production\Application\DailyReports\OvertimeRate;
use Modules\Production\Application\DailyReports\WorkerChoice;
use Modules\Production\Domain\DailyReports\TaskCosting;
use Modules\Production\Domain\ProductionChoices;
use Modules\Production\Filament\Resources\DailyReports\DailyReportLayout;
use Modules\Production\Filament\Resources\DailyReports\DailyReportResource;
use Modules\Production\Models\DailyReport;

/**
 * 新規 of 08. 日報入力 (2026-11, mobile first): a panel over the whole screen — on the list and on the dashboard
 * (新規作成) — that asks for the essential fields one step at a time (STEPS: 注番, 機械名 with the job's machines first,
 * 開始 / 終了 / 休憩 on one screen with the worker's most used times, 日種別 + 勤務種別, 出来上 / 作業人数 / 回数 on one
 * screen, 品質チェック, ケガ — user 2026-12-04), then shows them for a check:
 * この内容で登録 saves, 追加情報を入力 adds the optional fields (DETAIL_FIELDS) first. 作業日 is today and 作業者 the
 * signed-in user unless changed there. Choices advance by themselves; typed values with 次へ / Enter (the walk, the
 * check and 再利用 are Core StepPanel's, as in every quick entry). The rules are those of the record form (BR-PR-05; 終了
 * after 開始); the figures follow from the model (TaskCosting, 勤務種別 残業 = overtime from 開始 to 終了). Fields the user
 * may not edit (フィールドのアクセス権) are left out and keep their defaults. A 注番 that already has a report the user may
 * see fills every value from its latest one (user 2026-12-04; not 作業日, 作業者 or the status update). After the save the list opens with the new
 * record marked (?created=). レコードを再利用する opens it with the copy (?duplicate=).
 */
final class QuickDailyReport extends StepPanel
{
    /** The steps of the essential fields, in order => their fields. */
    public const STEPS = [
        'order' => ['order_id'],
        'machine' => ['machine_id'],
        'times' => ['started_at', 'ended_at', 'break_time'],
        'types' => ['day_type', 'work_type'],
        'output' => ['produced', 'crew', 'changeover_count'],
        'quality' => ['quality_checks'],
        'damage' => ['damaged_before', 'damaged_after'],
    ];

    /** The optional fields, in the order of the record form. */
    public const DETAIL_FIELDS = ['worked_on', 'user_id', 'changeover_minutes', 'cardboard_id', 'cardboard_used', 'partition_id', 'partition_used', 'glue',
        'glue_cost', 'gloves', 'update_status', 'new_status', 'difficulty', 'notes'];

    /** Times offered with one tap when the worker has used fewer than USUAL_TIMES of their own. */
    public const TIME_CHOICES = [
        'started_at' => ['08:00', '08:30', '09:00', '13:00'],
        'ended_at' => ['12:00', '17:00', '17:30', '18:00'],
        'break_time' => ['00:00', '00:30', '00:45', '01:00'],
    ];

    /** How many times of the worker's own are offered per field (most used first). */
    public const USUAL_TIMES = 4;

    /** The worker's latest reports their most used times are counted from. */
    public const USUAL_FROM = 200;

    /**
     * 注番 options (user 2026-12-04): a job whose latest 日報 (anyone's) was created this many working days of the
     * 会社カレンダー ago or earlier is not offered any more — today's work and the last working day's keep it (Friday's
     * on Monday too).
     */
    public const IDLE_DAYS = 2;

    /** Fields of a copy or a fill that are the entry's own (as the record form's copy). */
    private const NOT_COPIED = ['worked_on', 'update_status', 'new_status'];

    /** 作業人数 offered with one tap. */
    public const CREW_CHOICES = ['1', '2', '3', '4'];

    /** Fields chosen with a tap. */
    private const TAPPED = ['order_id', 'machine_id', 'started_at', 'ended_at', 'break_time', 'crew'];

    /** Taps that move on to the next step (the others share their screen with more fields). */
    private const ADVANCING = ['order_id', 'machine_id'];

    private const DECIMALS = ['produced', 'crew', 'changeover_count', 'damaged_before', 'damaged_after', 'changeover_minutes', 'cardboard_used', 'partition_used',
        'glue_cost'];

    /** 注番・品名 search of the 注番 step; emptied on every new screen. */
    public string $orderSearch = '';

    /** @var array<string, list<string>> the time chips of 開始 / 終了 / 休憩 (usualTimes()), read when that step opens */
    #[Locked]
    public array $usualTimes = [];

    /** whose times $usualTimes are */
    #[Locked]
    public ?int $usualTimesOf = null;

    /** the report the values were filled from on choosing the 注番 (fillFromOrder()) */
    #[Locked]
    public ?int $filledFrom = null;

    public static function resource(): string
    {
        return DailyReportResource::class;
    }

    public function start(): void
    {
        $this->filledFrom = null;
        parent::start();
    }

    /** A choice tapped (注番, 機械名, a time, 作業人数): kept; 注番 and 機械名 move on to the next step. */
    public function choose(string $field, string $value): void
    {
        if (! in_array($field, self::TAPPED, true) || ! $this->editable($field)) {
            return;
        }

        if ($field === 'order_id') {
            $this->fillFromOrder((int) $value);
        }
        $this->data[$field] = in_array($field, self::ADVANCING, true) ? (int) $value : $value;
        $this->resetErrorBag('data.'.$field);
        if (in_array($field, self::ADVANCING, true)) {
            $this->next();
        }
    }

    /**
     * The chips of a time field: the worker's most used times, then the usual ones.
     *
     * @return list<string>
     */
    public function timeChoices(string $field): array
    {
        return $this->usualTimes[$field] ?? self::TIME_CHOICES[$field] ?? [];
    }

    /**
     * 開始 / 終了 / 休憩 the worker used most in their latest reports (USUAL_FROM; ties: the more recent first), up to
     * USUAL_TIMES per field, filled up with TIME_CHOICES; one query.
     *
     * @return array<string, list<string>>
     */
    public static function usualTimes(?int $workerId): array
    {
        $reports = $workerId === null ? collect() : DailyReport::query()->where('user_id', $workerId)->orderByDesc('worked_on')->orderByDesc('id')
            ->limit(self::USUAL_FROM)->get(['started_at', 'ended_at', 'break_time']);

        $choices = [];
        foreach (self::TIME_CHOICES as $field => $fallback) {
            $counts = [];
            foreach ($reports as $report) {
                $time = $report->getAttribute($field);
                if (is_string($time) && preg_match('/^\d{2}:\d{2}/', $time) === 1) {
                    $time = substr($time, 0, 5);
                    $counts[$time] = ($counts[$time] ?? 0) + 1;
                }
            }
            arsort($counts); // stable: equal counts keep the more recent first
            $times = array_slice(array_map(strval(...), array_keys($counts)), 0, self::USUAL_TIMES);
            foreach ($fallback as $time) {
                if (count($times) < self::USUAL_TIMES && ! in_array($time, $times, true)) {
                    $times[] = $time;
                }
            }
            $choices[$field] = $times;
        }

        return $choices;
    }

    /** 品質チェック: all three at once. */
    public function checkAllQuality(): void
    {
        $this->data['quality_checks'] = ProductionChoices::QUALITY_CHECKS;
    }

    /** 作業者 is the user themselves for those who may not name anyone else (WorkerChoice, user 2026-12-17): not asked. */
    public function editable(string $field): bool
    {
        if ($field === 'user_id' && WorkerChoice::onlyFor(self::signedIn()) !== null) {
            return false;
        }

        return parent::editable($field);
    }

    private static function signedIn(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    /** この内容で登録 / 登録: saved; the list then shows the new record. */
    public function register(): void
    {
        abort_unless(DailyReportResource::canCreate(), 403);

        $this->check([...$this->askedFields(), ...$this->detailFields()], jump: true);

        $report = DB::transaction(fn (): DailyReport => DailyReport::query()->create($this->attributesToSave()));

        $app = DailyReportResource::app();
        $user = auth()->user();
        if ($app === null || $app->record_history_enabled) {
            app(RecordHistory::class)->record($report, $user instanceof User ? $user->id : null);
        }

        Done::make('登録しました', '保存が完了し、一覧と集計に反映しました。')->send();
        $this->redirect(DailyReportResource::getUrl('index', ['created' => $report->getKey()]));
    }

    /**
     * The essential steps the user may fill in (a step whose fields they may not edit is left out).
     *
     * @return list<string>
     */
    public function steps(): array
    {
        return array_values(array_filter(array_keys(self::STEPS), fn (string $step): bool => array_filter(self::STEPS[$step], $this->editable(...)) !== []));
    }

    /** @return list<string> */
    public function detailFields(): array
    {
        return array_values(array_filter(self::DETAIL_FIELDS, $this->editable(...)));
    }

    public function label(string $field): string
    {
        return DailyReportLayout::label($field);
    }

    /**
     * 注番・品名 search: the worker's latest jobs and then the newest ones, only jobs still offered (offered(): not
     * 売上完了, not idle); typed words find 注番 / 品名 among every job the user may choose, those hidden too (user
     * 2026-12-04).
     *
     * @return list<array{id: int, number: string, product: string}>
     */
    #[Computed]
    public function orderOptions(): array
    {
        $columns = ['id', 'order_number', 'product_name'];
        $search = trim($this->orderSearch);
        if ($search !== '') {
            $orders = self::orders()->select($columns)->whereNotNull('order_number')
                ->where(function (Builder $query) use ($search): void {
                    SearchQuery::where($query, 'order_number', $search);
                    SearchQuery::where($query, 'product_name', $search, 'or');
                })
                ->orderByDesc('id')->limit(8)->get();
        } else {
            $recent = DailyReport::query()->where('user_id', $this->workerId())->whereNotNull('order_id')->groupBy('order_id')
                ->orderByRaw('MAX(id) DESC')->limit(4)->pluck('order_id')->map(fn (mixed $id): int => (int) $id)->all();
            $byId = $recent === [] ? collect() : self::offered(self::orders())->select($columns)->whereKey($recent)->get()->keyBy('id');
            $orders = collect($recent)->map(fn (int $id): ?Order => $byId->get($id))->filter()
                ->merge(self::offered(self::orders())->select($columns)->whereNotNull('order_number')->whereKeyNot($recent)->orderByDesc('id')->limit(8 - count($byId))->get());
        }

        return $orders->map(fn (Order $order): array => ['id' => $order->id, 'number' => (string) $order->order_number, 'product' => (string) $order->product_name])
            ->values()->all();
    }

    /** @return array{number: string, product: string, quantity: string, remaining: string, status: string}|null */
    #[Computed]
    public function selectedOrder(): ?array
    {
        $order = is_numeric($this->data['order_id'] ?? null) ? self::orders()->find((int) $this->data['order_id']) : null;

        return $order === null ? null : [
            'number' => (string) $order->order_number,
            'product' => (string) $order->product_name,
            'quantity' => self::format($order->quantity),
            'remaining' => self::format($order->getAttribute('manufacturing_remaining')),
            'status' => (string) $order->status,
        ];
    }

    /**
     * 機械名: the job's machines (or the suggestions from its 品名) first (DailyReportLayout::machinesOfOrder), then the rest.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function machineOptions(): array
    {
        return DailyReportLayout::machineOptions(is_numeric($this->data['order_id'] ?? null) ? (int) $this->data['order_id'] : null);
    }

    /**
     * 機械名 suggested from the 品名 of a 注番 without 日報 yet (DailyReportLayout::suggestedMachines): first, with a dashed blue border.
     *
     * @return list<int>
     */
    #[Computed]
    public function suggestedMachines(): array
    {
        return $this->screen === 'machine'
            ? DailyReportLayout::suggestedMachines(is_numeric($this->data['order_id'] ?? null) ? (int) $this->data['order_id'] : null)
            : [];
    }

    /**
     * 作業者: the employees 在籍中 (newest first) and the one chosen.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function workerOptions(): array
    {
        return User::query()
            ->where(fn (Builder $query): Builder => $query->where('employment_status', EmploymentStatus::Active->value)->orWhereKey($this->workerId()))
            ->orderByDesc('id')->pluck('name', 'id')->mapWithKeys(fn (mixed $name, int|string $id): array => [(int) $id => (string) $name])->all();
    }

    /**
     * The jobs of 04. 受注入力 the search may offer: those the user may see, or those of their visible reports (security
     * review 2026-11-14 — any job could be found and its 品名 / 数量 read).
     *
     * @return Builder<Order>
     */
    private static function orders(): Builder
    {
        return OrderResource::visibleOr(Order::query(), DailyReportResource::getEloquentQuery()->select('daily_reports.order_id'));
    }

    /**
     * The jobs the 注番 step offers (user 2026-12-04): not 売上完了 (売上残数量 ≥ 1, as 04's 売上完了 view and 06's lookup)
     * and not idle — without a 日報 yet, or with one (anyone's) created since the start of the working day IDLE_DAYS - 1
     * working days before today (会社カレンダー: not Sundays, 祝日 or 会社休日).
     *
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public static function offered(Builder $query): Builder
    {
        $since = app(CompanyCalendar::class)->workingDayBefore(CarbonImmutable::today(), self::IDLE_DAYS - 1)->startOfDay();
        $reports = fn (): Builder => DailyReport::query()->whereColumn('daily_reports.order_id', 'orders.id');

        return $query->unsold()->where(fn (Builder $query): Builder => $query
            ->whereNotExists($reports()->select(DB::raw(1))->toBase())
            ->orWhereExists($reports()->select(DB::raw(1))->where('daily_reports.created_at', '>=', $since)->toBase()));
    }

    /** @return array<int, string> ダンボール of 19. 消耗品マスタ */
    #[Computed]
    public function boxOptions(): array
    {
        return Consumable::query()->where('kind', ConsumableKind::Cardboard->value)->orderByDesc('name')->pluck('name', 'id')
            ->mapWithKeys(fn (mixed $name, int|string $id): array => [(int) $id => (string) $name])->all();
    }

    /**
     * 作業時間 / 残業時間 of the entered times and 勤務種別 (TaskCosting::hours).
     *
     * @return array{work: ?string, overtime: ?string, machine: ?string}
     */
    #[Computed]
    public function hours(): array
    {
        return TaskCosting::hours(($this->data['work_type'] ?? null) === ProductionChoices::WORK_OVERTIME, self::text($this->data['started_at'] ?? null),
            self::text($this->data['ended_at'] ?? null), self::text($this->data['break_time'] ?? null));
    }

    /**
     * The check: label, value, the step it is changed on and its (first) field — a row per field on the screens of
     * several fields (開始 / 終了 / 休憩, 出来上 / 作業人数 / 回数).
     *
     * @return list<array{label: string, value: string, screen: string, field: string}>
     */
    public function summary(): array
    {
        $data = $this->data;
        $value = fn (string $field): string => self::text($data[$field] ?? null) ?? '';
        $hours = $this->hours();
        $rows = [
            'order_id' => [$this->label('order_id'), ($order = $this->selectedOrder()) !== null ? trim($order['number'].'　'.$order['product']) : ''],
            'machine_id' => [$this->label('machine_id'), $this->machineOptions()[(int) ($data['machine_id'] ?? 0)] ?? ''],
            'started_at' => [$this->label('started_at'), $value('started_at')],
            'ended_at' => [$this->label('ended_at'), $value('ended_at')],
            'break_time' => [$this->label('break_time'), $value('break_time')],
            'day_type' => [$this->label('day_type').'・'.$this->label('work_type'), $value('day_type').'・'.$value('work_type')],
            'produced' => [$this->label('produced'), self::format($data['produced'] ?? null, '枚')],
            'crew' => [$this->label('crew'), self::format($data['crew'] ?? null, '人')],
            'changeover_count' => [$this->label('changeover_count'), self::format($data['changeover_count'] ?? null, '回')],
            'quality_checks' => [$this->label('quality_checks'), implode('、', array_intersect(ProductionChoices::QUALITY_CHECKS, (array) ($data['quality_checks'] ?? [])))],
            'damaged_before' => [$this->label('damaged_before').' / '.$this->label('damaged_after'), self::format($data['damaged_before'] ?? null, '枚').' / '.self::format($data['damaged_after'] ?? null, '枚')],
        ];

        $summary = [];
        foreach ($this->steps() as $step) {
            // 日種別・勤務種別 and ケガ(前/後) are one row; the other screens a row per field the user may edit
            $fields = in_array($step, ['types', 'damage'], true) ? [self::STEPS[$step][0]] : $this->stepFields($step);
            foreach ($fields as $field) {
                $summary[] = ['label' => $rows[$field][0], 'value' => $rows[$field][1], 'screen' => $step, 'field' => $field];
            }
        }
        foreach (['work_hours' => $hours['work'], 'overtime_hours' => $hours['overtime']] as $field => $figure) {
            $summary[] = ['label' => $this->label($field), 'value' => is_numeric($figure) ? self::format($figure, '時間') : '', 'screen' => '', 'field' => $field];
        }
        if ($this->editable('worked_on')) {
            $summary[] = ['label' => $this->label('worked_on'), 'value' => $value('worked_on'), 'screen' => self::DETAILS, 'field' => 'worked_on'];
        }
        if ($this->editable('user_id')) {
            $summary[] = ['label' => $this->label('user_id'), 'value' => $this->workerOptions()[$this->workerId()] ?? '', 'screen' => self::DETAILS, 'field' => 'user_id'];
        }

        return $summary;
    }

    public function render(): View
    {
        return view('production::filament.quick-daily-report');
    }

    protected function showing(string $screen, string $direction): void
    {
        $this->orderSearch = '';
        // the time chips: read once per worker while the panel is open (not on every tap of the screen)
        if ($screen === 'times' && ($this->usualTimes === [] || $this->usualTimesOf !== $this->workerId())) {
            $this->usualTimes = self::usualTimes($this->workerId());
            $this->usualTimesOf = $this->workerId();
        }
    }

    /**
     * 注番 chosen (user 2026-12-04): when the job already has a report the user may see, its latest fills every value of
     * the entry — 作業日, 作業者 and the status update stay the entry's own. Choosing another 注番 without one after such a
     * fill puts the defaults back. One query; nothing when the same 注番 is tapped again.
     */
    private function fillFromOrder(int $orderId): void
    {
        if ((int) ($this->data['order_id'] ?? 0) === $orderId) {
            return;
        }

        $source = DailyReportResource::getEloquentQuery()->where('daily_reports.order_id', $orderId)
            ->orderByDesc('daily_reports.worked_on')->orderByDesc('daily_reports.id')->first();
        if (! $source instanceof DailyReport && $this->filledFrom === null) {
            return;
        }

        $values = $source instanceof DailyReport ? $this->valuesOf($source) : $this->defaults();
        foreach ($values as $field => $value) {
            if (! in_array($field, [...self::NOT_COPIED, 'user_id', 'order_id'], true)) {
                $this->data[$field] = $value;
            }
        }
        $this->filledFrom = $source instanceof DailyReport ? $source->id : null;
    }

    /** @return list<string> */
    protected function stepFields(string $step): array
    {
        return array_values(array_filter(self::STEPS[$step] ?? [], $this->editable(...)));
    }

    /** @return list<string> */
    protected function detailFieldNames(): array
    {
        return $this->detailFields();
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        $user = auth()->user();

        return [
            'order_id' => null, 'machine_id' => null,
            'started_at' => ProductionChoices::DEFAULT_START, 'ended_at' => ProductionChoices::DEFAULT_END, 'break_time' => ProductionChoices::DEFAULT_BREAK,
            'day_type' => ProductionChoices::DAY_TYPES[0], 'work_type' => ProductionChoices::WORK_TYPES[0],
            'produced' => '', 'crew' => ProductionChoices::DEFAULT_CREW, 'changeover_count' => '', 'quality_checks' => [], 'damaged_before' => '0', 'damaged_after' => '0',
            'worked_on' => now()->toDateString(), 'user_id' => $user instanceof User ? $user->id : null,
            'changeover_minutes' => '', 'cardboard_id' => null, 'cardboard_used' => '', 'partition_id' => null, 'partition_used' => '', 'glue' => null, 'glue_cost' => '',
            'gloves' => false, 'update_status' => false, 'new_status' => null, 'difficulty' => null, 'notes' => '',
        ];
    }

    /**
     * The copy: the task's entered values, for today and without the status update (as the record form's copy).
     *
     * @return array<string, mixed>
     */
    protected function copyOf(Model $source): array
    {
        return $this->valuesOf($source);
    }

    /**
     * A report's values as the entry's (レコードを再利用する, the fill of a 注番): the defaults for 作業日, the status update
     * and the fields the user may not edit.
     *
     * @return array<string, mixed>
     */
    private function valuesOf(Model $source): array
    {
        $data = $this->defaults();
        foreach (array_keys($data) as $field) {
            if (in_array($field, self::NOT_COPIED, true) || ! $this->editable($field)) {
                continue;
            }
            $value = $source->getAttribute($field);
            $data[$field] = match (true) {
                in_array($field, ['started_at', 'ended_at', 'break_time'], true) => is_string($value) ? substr($value, 0, 5) : $data[$field],
                in_array($field, self::DECIMALS, true) => is_numeric($value) ? self::plain((string) $value) : '',
                $field === 'quality_checks' => array_values((array) $value),
                $field === 'gloves' => (bool) $value,
                default => $value ?? $data[$field],
            };
        }

        return $data;
    }

    /** @return array<string, list<mixed>> the rules of the record form (DailyReportLayout), on `data.<field>` */
    protected function validationRules(): array
    {
        $number = ['nullable', 'numeric', 'decimal:0,4', 'min:-999999999999', 'max:999999999999'];
        $required = ['required', 'numeric', 'decimal:0,4', 'min:-999999999999', 'max:999999999999'];
        $boxes = Rule::exists('consumables', 'id')->where('kind', ConsumableKind::Cardboard->value);

        return [
            'data.order_id' => ['required', 'integer', Rule::exists((new Order)->getTable(), 'id'),
                new VisibleChoice(OrderResource::class, Order::class, fn (): Builder => DailyReportResource::getEloquentQuery()->select('daily_reports.order_id'))],
            'data.machine_id' => ['required', 'integer', Rule::exists((new Machine)->getTable(), 'id')],
            'data.started_at' => ['required', 'date_format:H:i'],
            'data.ended_at' => ['required', 'date_format:H:i', $this->afterStart(...)],
            'data.break_time' => ['nullable', 'date_format:H:i'],
            'data.day_type' => ['required', Rule::in(ProductionChoices::DAY_TYPES)],
            'data.work_type' => ['required', Rule::in(ProductionChoices::WORK_TYPES), OvertimeRate::rule(fn (): mixed => $this->data['user_id'] ?? null)],
            'data.produced' => $required,
            'data.crew' => ['required', 'numeric', 'decimal:0,4', 'min:1', 'max:999999999999'],
            'data.changeover_count' => $number,
            'data.quality_checks' => ['required', 'array', 'min:1'],
            'data.quality_checks.*' => [Rule::in(ProductionChoices::QUALITY_CHECKS)],
            'data.damaged_before' => $required,
            'data.damaged_after' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:999999999999'],
            'data.worked_on' => ['required', 'date_format:Y-m-d'],
            'data.user_id' => ['required', 'integer', Rule::exists((new User)->getTable(), 'id')],
            'data.changeover_minutes' => $number,
            'data.cardboard_id' => ['nullable', 'integer', $boxes],
            'data.cardboard_used' => $number,
            'data.partition_id' => ['nullable', 'integer', $boxes],
            'data.partition_used' => $number,
            'data.glue' => ['nullable', Rule::in(ProductionChoices::GLUES)],
            'data.glue_cost' => $number,
            'data.gloves' => ['boolean'],
            'data.update_status' => ['boolean'],
            'data.new_status' => ['nullable', Rule::in(OrderChoices::STATUSES)],
            'data.difficulty' => ['nullable', Rule::in(ProductionChoices::DIFFICULTIES)],
            'data.notes' => ['nullable', 'string', 'max:4000'],
        ];
    }

    /** 終了時間 after 開始時間 (a task within the day). */
    private function afterStart(string $attribute, mixed $value, Closure $fail): void
    {
        $start = TaskCosting::seconds(self::text($this->data['started_at'] ?? null));
        $end = TaskCosting::seconds(self::text($value));
        if ($start !== null && $end !== null && $end <= $start) {
            $fail($this->label('ended_at').'は'.$this->label('started_at').'より後の時刻を入力してください。');
        }
    }

    /** @return array<string, string> */
    protected function validationLabels(): array
    {
        $labels = [];
        foreach ([...array_merge(...array_values(self::STEPS)), ...self::DETAIL_FIELDS] as $field) {
            $labels['data.'.$field] = $this->label($field);
        }
        $labels['data.quality_checks.*'] = $this->label('quality_checks');

        return $labels;
    }

    /**
     * The task as saved: blanks as null; fields the user may not edit keep their defaults.
     *
     * @return array<string, mixed>
     */
    private function attributesToSave(): array
    {
        $defaults = $this->defaults();
        $data = [];
        foreach ($defaults as $field => $default) {
            $data[$field] = $this->editable($field) ? ($this->data[$field] ?? $default) : $default;
        }

        $id = fn (mixed $value): ?int => is_numeric($value) ? (int) $value : null;
        $blank = fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : $value;
        $update = (bool) $data['update_status'];

        return [
            'worked_on' => $data['worked_on'],
            'user_id' => $id($data['user_id']),
            'order_id' => $id($data['order_id']),
            'machine_id' => $id($data['machine_id']),
            'started_at' => $data['started_at'],
            'ended_at' => $data['ended_at'],
            'break_time' => $blank($data['break_time']),
            'day_type' => $data['day_type'],
            'work_type' => $data['work_type'],
            ...array_map($blank, array_intersect_key($data, array_flip(self::DECIMALS))),
            'quality_checks' => array_values(array_intersect(ProductionChoices::QUALITY_CHECKS, (array) $data['quality_checks'])),
            'cardboard_id' => $id($data['cardboard_id']),
            'partition_id' => $id($data['partition_id']),
            'glue' => $blank($data['glue']),
            'gloves' => (bool) $data['gloves'],
            'update_status' => $update,
            'new_status' => $blank($data['new_status']),
            'difficulty' => $blank($data['difficulty']),
            'notes' => $blank($data['notes']),
        ];
    }

    private function workerId(): ?int
    {
        return is_numeric($this->data['user_id'] ?? null) ? (int) $this->data['user_id'] : null;
    }

    private static function text(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    /** 「3,000枚」 */
    private static function format(mixed $value, string $unit = ''): string
    {
        return is_numeric($value) ? number_format((float) $value, str_contains(self::plain((string) $value), '.') ? strlen(explode('.', self::plain((string) $value))[1]) : 0).$unit : '';
    }

    /** 800.0000 → 800, 1.5000 → 1.5 */
    private static function plain(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
