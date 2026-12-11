<?php

/*
 * One business cycle of 白石封筒 through the screens and buttons, app after app (SYSTEM_BRAIN BP-03 → BP-08, BP-10):
 * 04 受注 (create / edit / 売上入力) → 05 仕入 → 08 日報 (quick entry) → 06 売上 → 10 納品書 / 11 請求書 (the 06 list
 * buttons) → 21 入金 → 23 / 23-2 売掛 → 07 支払 → 23B 買掛 → 16 申請 (quick entry, 申請する, 承認) → deletes with their
 * guards and roll-backs, and finally what the 取引先 see in the 取引先ポータル (PP-12: their own side of the money).
 * Check of 2026-12-11 (user request: create, modify, delete and button checks of every activity of the company).
 */

use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;
use Modules\Core\Application\Apps\AppLifecycle;
use Modules\Core\Domain\Apps\AppAbility;
use Modules\Core\Domain\Apps\AppStatus;
use Modules\Core\Domain\Apps\PermissionSubject;
use Modules\Core\Models\BusinessApp;
use Modules\Core\Models\Space;
use Modules\HumanResources\Domain\LeaveRequests\LeaveRequestStatus;
use Modules\HumanResources\Filament\Resources\LeaveRequests\LeaveRequestResource;
use Modules\HumanResources\Filament\Resources\LeaveRequests\Pages\ViewLeaveRequest;
use Modules\HumanResources\Filament\Resources\LeaveRequests\QuickEntry\QuickLeaveRequest;
use Modules\HumanResources\Models\LeaveRequest;
use Modules\MasterData\Models\Machine;
use Modules\MasterData\Models\Partner;
use Modules\Orders\Filament\Resources\Orders\OrderResource;
use Modules\Orders\Filament\Resources\Orders\Pages\CreateOrder;
use Modules\Orders\Filament\Resources\Orders\Pages\EditOrder;
use Modules\Orders\Filament\Resources\Orders\Pages\ViewOrder;
use Modules\Orders\Models\Order;
use Modules\PartnerPortal\Models\PartnerAccount;
use Modules\Production\Filament\Resources\DailyReports\DailyReportResource;
use Modules\Production\Filament\Resources\DailyReports\Pages\ViewDailyReport;
use Modules\Production\Filament\Resources\DailyReports\QuickEntry\QuickDailyReport;
use Modules\Production\Models\DailyReport;
use Modules\Purchasing\Filament\Resources\Payments\Pages\CreatePayment;
use Modules\Purchasing\Filament\Resources\Payments\PaymentResource;
use Modules\Purchasing\Filament\Resources\Purchases\Pages\CreatePurchase;
use Modules\Purchasing\Filament\Resources\Purchases\Pages\EditPurchase;
use Modules\Purchasing\Filament\Resources\Purchases\Pages\ViewPurchase;
use Modules\Purchasing\Filament\Resources\Purchases\PurchaseResource;
use Modules\Purchasing\Models\PayableMonth;
use Modules\Purchasing\Models\Payment;
use Modules\Purchasing\Models\Purchase;
use Modules\Sales\Domain\Receivables\ReceivableBasis;
use Modules\Sales\Filament\Resources\DeliveryNotes\DeliveryNoteResource;
use Modules\Sales\Filament\Resources\Invoices\InvoiceResource;
use Modules\Sales\Filament\Resources\Invoices\Pages\EditInvoice;
use Modules\Sales\Filament\Resources\Receipts\Pages\EditReceipt;
use Modules\Sales\Filament\Resources\Receipts\ReceiptResource;
use Modules\Sales\Filament\Resources\Receivables\CycleReceivableResource;
use Modules\Sales\Filament\Resources\Receivables\ReceivableResource;
use Modules\Sales\Filament\Resources\Sales\Pages\CreateSale;
use Modules\Sales\Filament\Resources\Sales\Pages\ListSales;
use Modules\Sales\Filament\Resources\Sales\Pages\ViewSale;
use Modules\Sales\Filament\Resources\Sales\SaleResource;
use Modules\Sales\Models\DeliveryNote;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\ReceivableMonth;
use Modules\Sales\Models\Sale;

/** The apps of one business cycle, published in one space as アプリ設定 would add them. */
function publishCycleApps(): void
{
    $resources = [OrderResource::class, PurchaseResource::class, PaymentResource::class, DailyReportResource::class, SaleResource::class,
        DeliveryNoteResource::class, InvoiceResource::class, ReceiptResource::class, ReceivableResource::class, CycleReceivableResource::class,
        LeaveRequestResource::class];
    $codes = [];
    $defaults = [];
    foreach ($resources as $resource) {
        $codes[$resource::appCode()] = $resource::appName();
        $defaults[$resource::appCode()] = $resource::appSettingDefaults();
    }
    app(AppLifecycle::class)->syncWithCode($codes, $defaults);
    $space = Space::query()->firstOrCreate(['panel_id' => 'erp', 'name' => '業務スペース']);
    BusinessApp::query()->whereIn('code', array_keys($codes))->get()->each(function (BusinessApp $app) use ($space): void {
        $app->forceFill(['status' => AppStatus::Published])->save();
        $app->spaces()->syncWithoutDetaching([$space->id]);
    });
}

function cycleAccount(Partner $partner): PartnerAccount
{
    $account = new PartnerAccount(['partner_id' => $partner->id, 'name' => '取引 担当', 'email' => 'p'.$partner->id.'@example.test']);
    $account->forceFill(['password' => 'secret-123', 'must_change_password' => false])->save();

    return $account;
}

beforeEach(function () {
    Filament::setCurrentPanel('erp');
    $this->travelTo(CarbonImmutable::parse('2026-10-21 10:00'));
    publishCycleApps();
    $this->admin = User::factory()->superAdmin()->create(['name' => '管理者']);
    $this->worker = User::factory()->create(['name' => '製造 太郎', 'work_rate' => 1200, 'overtime_rate' => 1500, 'worker_code' => 'W01']);
    $this->customer = Partner::query()->create([
        'name' => '株式会社得意先', 'short_name' => '得意先', 'code' => 'C100', 'is_customer' => true, 'closing_day' => '20日', 'rounding' => '切捨',
        'postal_code' => '530-0001', 'address' => '大阪市北区1-1', 'invoice_issuance' => '郵送', 'delivery_note_issuance' => '郵送',
        'collection_month' => '翌月', 'collection_day' => '末日',
    ]);
    $this->supplier = Partner::query()->create([
        'name' => '紙商事', 'short_name' => '紙商', 'code' => 'S100', 'is_supplier' => true, 'purchase_category' => '03.材料仕入',
        'supplier_tax_mode' => '外', 'supplier_rounding' => '四捨五入',
    ]);
    $this->machine = Machine::query()->create(['name' => '製袋機1号', 'code' => 'M01', 'machine_rate' => '3000', 'processing_rate' => '0.5']);
});

it('runs one business cycle through the screens: order, purchase, daily report, sale, documents, receipt, payment, leave, deletes and the portal', function () {
    $this->actingAs($this->admin);

    // ---- 04 受注入力: create, edit ------------------------------------------------------------------------------------
    $undo = Repeater::fake();
    Livewire::test(CreateOrder::class)
        ->fillForm(['customer_id' => $this->customer->id, 'product_name' => '長3封筒', 'quantity' => '10000', 'sales_amount' => '120000', 'status' => '断裁作業中'])
        ->call('create')
        ->assertHasNoFormErrors();
    $undo();
    $order = Order::query()->sole();
    expect($order->order_number)->toBe('sfk-0000001')->and($order->closing_day)->toBe('20日');

    $undo = Repeater::fake();
    Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
        ->fillForm(['quantity' => '12000', 'sales_amount' => '144000'])
        ->call('save')
        ->assertHasNoFormErrors();
    $undo();
    expect($order->fresh()->getAttribute('sales_remaining'))->toBe('12000.0000');

    // ---- 05 仕入入力: create, edit — the job's 仕入金額 and 23B 買掛 follow -----------------------------------------------
    Livewire::test(CreatePurchase::class)
        ->fillForm(['supplier_id' => $this->supplier->id])
        ->fillForm(['purchased_on' => '2026-10-10', 'order_id' => $order->id, 'product_name' => 'クラフト紙', 'quantity' => '1000', 'unit_price' => '20'])
        ->call('create')
        ->assertHasNoFormErrors();
    $purchase = Purchase::query()->sole();
    expect($purchase->total)->toBe(20000)->and($order->fresh()->purchase_cost_total)->toBe(20000);

    Livewire::test(EditPurchase::class, ['record' => $purchase->getRouteKey()])->fillForm(['quantity' => '1500'])->call('save')->assertHasNoFormErrors();
    expect($purchase->fresh()->total)->toBe(30000)
        ->and($order->fresh()->purchase_cost_total)->toBe(30000)
        ->and(PayableMonth::query()->where('supplier_id', $this->supplier->id)->where('year_month', '2026-10')->sole()->purchase_amount)->toBe(30000);
    Livewire::test(ViewPurchase::class, ['record' => $purchase->getRouteKey()])->assertOk()->assertSee(['クラフト紙', '¥30,000']);

    // ---- 08 日報入力: the quick entry — the job's 製造数 / 社内原価 follow ----------------------------------------------
    $panel = Livewire::test(QuickDailyReport::class, ['open' => true]);
    foreach (['order_id' => $order->id, 'machine_id' => $this->machine->id, 'worked_on' => '2026-10-20', 'started_at' => '08:00', 'ended_at' => '17:00',
        'break_time' => '01:00', 'produced' => '6000', 'crew' => '1', 'quality_checks' => ['前', '中', '後'], 'user_id' => $this->worker->id] as $field => $value) {
        $panel->set('data.'.$field, $value);
    }
    $panel->call('register')->assertHasNoErrors();
    $report = DailyReport::query()->sole();
    expect($report->internal_cost)->toBeGreaterThan(0)
        ->and($order->fresh()->getAttribute('manufactured_quantity'))->toBe('6000.0000')
        ->and($order->fresh()->internal_cost)->toBe($report->internal_cost);
    Livewire::test(ViewDailyReport::class, ['record' => $report->getRouteKey()])->assertOk()->assertSee($order->order_number);

    // ---- 06 売上入力 from 売上入力 of the 04 record --------------------------------------------------------------------
    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
        ->assertActionVisible(TestAction::make('enterSale'))
        ->assertActionHasUrl(TestAction::make('enterSale'), SaleResource::getUrl('create', ['order' => $order->id]));
    Livewire::withQueryParams(['order' => $order->id])->test(CreateSale::class)
        ->assertSchemaStateSet(['customer_id' => $this->customer->id, 'order_id' => $order->id, 'product_name' => '長3封筒'])
        ->fillForm(['kind' => '通常売上', 'sold_on' => '2026-10-15', 'delivery_due_on' => '2026-10-16', 'quantity' => '6000', 'unit' => '枚',
            'unit_price' => '12', 'amount' => '72000', 'tax_rate' => '10%'])
        ->call('create')
        ->assertHasNoFormErrors();
    $sale = Sale::query()->sole();
    expect($sale->tax)->toBe(7200)
        ->and($order->fresh()->sold_quantity)->toBe('6000.0000')
        ->and((int) $order->fresh()->sold_amount)->toBe(72000)
        ->and($order->fresh()->getAttribute('sales_remaining'))->toBe('6000.0000');

    // ---- 10 納品書 / 11 請求書 from the 06 list buttons --------------------------------------------------------------
    Livewire::test(ListSales::class)
        ->callAction('createInvoices', data: ['invoiced_on' => '2026-10-20'])
        ->assertNotified() // nothing checked: asks for a selection
        ->set('selectedTableRecords', [(string) $sale->id])
        ->callAction('createDeliveryNotes')
        ->assertNotified('納品書レコードの作成が完了しました（1件）')
        ->set('selectedTableRecords', [(string) $sale->id])
        ->callAction('createInvoices', data: ['invoiced_on' => '2026-10-20'])
        ->assertNotified('請求書レコードの作成が完了しました（1件）');
    $note = DeliveryNote::query()->sole();
    $invoice = Invoice::query()->sole();
    expect($note->subtotal)->toBe(72000)->and($invoice->billed_total)->toBe(79200)->and($invoice->receipt)->not->toBeNull();

    // issue them (送付 済) so the customer sees them (PP-02)
    $note->update(['send_status' => '済']);
    Livewire::test(EditInvoice::class, ['record' => $invoice->getRouteKey()])->fillForm(['send_status' => '済'])->call('save')->assertHasNoFormErrors();
    expect($invoice->fresh()->send_status)->toBe('済');

    // ---- 21 入金: a part payment — 23 売掛 follows ------------------------------------------------------------------
    $this->travelTo(CarbonImmutable::parse('2026-11-10 10:00'));
    $undo = Repeater::fake();
    Livewire::test(EditReceipt::class, ['record' => $invoice->receipt->getRouteKey()])
        ->fillForm(['lines' => [['received_on' => '2026-11-05', 'amount' => '50000', 'fee' => '0', 'discount' => null, 'method' => '振込', 'bank' => '三菱UFJ銀行']]])
        ->call('save')
        ->assertHasNoFormErrors();
    $undo();
    expect($invoice->receipt->fresh()->settled_amount)->toBe(50000)
        ->and(ReceivableMonth::query()->ofBasis(ReceivableBasis::Calendar)->where('customer_id', $this->customer->id)->where('year_month', '2026-10')->sole()->closing_balance)->toBe(79200)
        ->and(ReceivableMonth::query()->ofBasis(ReceivableBasis::Calendar)->where('customer_id', $this->customer->id)->where('year_month', '2026-11')->sole()->closing_balance)->toBe(29200);

    // ---- 07 支払入力 — 23B 買掛 follows -----------------------------------------------------------------------------
    $undo = Repeater::fake();
    Livewire::test(CreatePayment::class)
        ->fillForm(['paid_on' => '2026-11-05', 'lines' => [['supplier_id' => $this->supplier->id, 'method' => '7.振込', 'amount' => '20000', 'notes' => '10月分']]])
        ->call('create')
        ->assertHasNoFormErrors();
    $undo();
    expect(Payment::query()->sole()->total)->toBe(20000)
        ->and(PayableMonth::query()->where('supplier_id', $this->supplier->id)->where('year_month', '2026-11')->sole()->paid)->toBe(20000);

    // ---- 16 申請管理: quick entry → 申請する → 承認 -------------------------------------------------------------------
    Livewire::test(QuickLeaveRequest::class, ['open' => true])
        ->call('choose', 'request_type', '休暇申請')
        ->call('choose', 'category', '有給休暇')
        ->set('data.target_on', '2026-11-20') // a date that is not a chip: typed, then 次へ
        ->call('next')
        ->assertSet('screen', 'reason')
        ->set('data.reason', '私用')
        ->call('next')
        ->assertSet('screen', 'review')
        ->call('register')
        ->assertHasNoErrors();
    $leave = LeaveRequest::query()->sole();
    // 申請する picks a マネージャー as 承認者 (a manager who may open the app)
    $manager = grantDashboards(User::factory()->create(['name' => '課長 次郎']), 'erp');
    $manager->forceFill(['is_manager' => true])->save();
    Space::query()->where('name', '業務スペース')->sole()->users()->attach($manager);
    BusinessApp::query()->where('code', LeaveRequest::APP_CODE)->sole()->permissions()->create(['subject_type' => PermissionSubject::Everyone,
        AppAbility::View->column() => true, AppAbility::Create->column() => true, AppAbility::Update->column() => true]);
    Livewire::test(ViewLeaveRequest::class, ['record' => $leave->getRouteKey()])->callAction(TestAction::make('submit'), data: ['approver_id' => $manager->id]);
    expect($leave->fresh()->status)->toBe(LeaveRequestStatus::Pending);
    Livewire::test(ViewLeaveRequest::class, ['record' => $leave->getRouteKey()])->callAction(TestAction::make('approve'));
    expect($leave->fresh()->status)->toBe(LeaveRequestStatus::Approved);

    // ---- 取引先ポータル: the customer's 買掛, the supplier's 売掛 (PP-12) -----------------------------------------------
    $this->actingAs(cycleAccount($this->customer), 'partner');
    // ホーム: the company's name, お知らせ and the messages button only (PP-13)
    $this->get('/partner')->assertOk()->assertSee(['株式会社得意先 様', 'お知らせ', 'pp-home-tile', '納品書', '請求書'])->assertDontSee('取引 担当');
    // the list's payment columns are hidden for now (user 2026-12-11); never 入金 words
    $this->get('/partner/invoices')->assertOk()->assertSee($invoice->number)->assertDontSee(['お支払済額', '一部入金', '未入金', '入金状況']);
    $this->get('/partner/invoices/'.$invoice->id)->assertOk()->assertSee($invoice->number)->assertDontSee(['お支払済額', 'お支払い履歴']);
    config(['partner-portal.invoice_payments_enabled' => true]); // shown again with the switch
    $this->get('/partner/invoices/'.$invoice->id)->assertOk()->assertSee(['お支払済額', '¥50,000', 'お支払い履歴']);
    config(['partner-portal.invoice_payments_enabled' => false]);
    $this->get('/partner/delivery-notes')->assertOk()->assertSee($note->number);
    $this->get('/partner/orders/'.$order->id)->assertNotFound(); // 注文状況 hidden for now (PP-13)

    $this->actingAs(cycleAccount($this->supplier), 'partner');
    $this->get('/partner/payments')->assertOk()->assertSee(['入金履歴', '¥20,000', '当月売掛残高']);
    $this->get('/partner/purchases')->assertOk()->assertSee('クラフト紙');

    // ---- deletes: guards and roll-backs ---------------------------------------------------------------------------
    $this->actingAs($this->admin);
    // a sale whose invoice already has 入金 cannot be deleted (legacy item 2.4)
    Livewire::test(ViewSale::class, ['record' => $sale->getRouteKey()])->mountAction('delete')->callMountedAction()->callMountedAction();
    expect(Sale::query()->whereKey($sale->id)->exists())->toBeTrue();

    // deleting the daily report and the purchase rolls the job back
    Livewire::test(ViewDailyReport::class, ['record' => $report->getRouteKey()])->mountAction('delete')->callMountedAction()->callMountedAction();
    Livewire::test(ViewPurchase::class, ['record' => $purchase->getRouteKey()])->mountAction('delete')->callMountedAction()->callMountedAction();
    expect(DailyReport::query()->count())->toBe(0)->and(Purchase::query()->count())->toBe(0);
    expect($order->fresh()->internal_cost)->toBe(0)
        ->and($order->fresh()->getAttribute('manufactured_quantity'))->toBe('0.0000')
        ->and($order->fresh()->purchase_cost_total)->toBe(0)
        // October has nothing left (its month row goes); the November payment stays as a credit of the supplier
        ->and((int) PayableMonth::query()->where('supplier_id', $this->supplier->id)->where('year_month', '2026-10')->value('purchase_amount'))->toBe(0)
        ->and(PayableMonth::query()->where('supplier_id', $this->supplier->id)->where('year_month', '2026-11')->sole()->closing_balance)->toBe(-20000);

    // a job with sales: the warning lists the sale as a link and asks 削除する / 削除しない (user 2026-12-11); deleting
    // unlinks the sale — it stays with its documents and receivables
    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
        ->mountAction('delete')
        ->assertMountedActionModalSee(['このレコードを削除しますか？', SaleResource::appName(), '1件のレコードとの関連付けが解除されます', $sale->sales_number, '削除しない'])
        ->callMountedAction()
        ->callMountedAction();
    expect(Order::query()->whereKey($order->id)->exists())->toBeFalse()
        ->and($sale->fresh()->order_id)->toBeNull()
        ->and($sale->fresh()->invoice_id)->toBe($invoice->id)
        ->and(ReceivableMonth::query()->ofBasis(ReceivableBasis::Calendar)->where('customer_id', $this->customer->id)->where('year_month', '2026-11')->sole()->closing_balance)->toBe(29200);
});
