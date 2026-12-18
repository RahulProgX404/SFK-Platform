<?php

/*
 * 08. 日報入力 on a phone, as factory workers file it (QuickDailyReport, user 2026-12-04): tap the 注番 and the machine,
 * step through the screens with 次へ, check, この内容で登録 — the 日報 is saved for the worker themselves (SEC-003).
 */

use App\Models\User;
use Modules\Core\Domain\Apps\AppAbility;
use Modules\MasterData\Models\Machine;
use Modules\MasterData\Models\Partner;
use Modules\Orders\Models\Order;
use Modules\Production\Models\DailyReport;

it('files a 日報 on a phone by tapping through the steps', function () {
    $worker = User::factory()->create(['name' => '製造 太郎', 'work_rate' => 1200, 'overtime_rate' => 1500, 'worker_code' => 'W01']);
    grantAbilities(openAppTo('daily-report', $worker), [AppAbility::Create]);
    openAppTo('order-entry', $worker);
    $customer = Partner::query()->create(['name' => '株式会社得意先', 'short_name' => '得意先', 'is_customer' => true]);
    $job = Order::query()->create(['customer_id' => $customer->id, 'product_name' => '長3封筒', 'quantity' => '10000', 'status' => '断裁作業中']);
    $machine = Machine::query()->create(['name' => '製袋機1号', 'code' => 'M01', 'machine_rate' => '3000', 'processing_rate' => '0.5']);
    $this->actingAs($worker);
    $next = 'button.sfk-qe-btn.is-primary:text-is("次へ")';

    visit('/erp/daily-reports?new=1')->on()->mobile()
        ->click($job->order_number)
        ->click('製袋機1号')
        ->click($next)                    // 開始 / 終了 / 休憩 as offered
        ->click($next)                    // 平日・通常
        ->type('#sfk-qe-produced', '3000')
        ->click($next)
        ->click('すべて選択')               // 品質チェック 前・中・後
        ->click($next)
        ->click($next)                    // no damage
        ->assertSee('この内容で登録')
        ->click('button.sfk-qe-btn.is-primary:text-is("この内容で登録")')
        ->assertSee('長3封筒')
        ->assertNoJavaScriptErrors();

    $report = DailyReport::query()->sole();
    expect($report->order_id)->toBe($job->id)
        ->and($report->machine_id)->toBe($machine->id)
        ->and($report->user_id)->toBe($worker->id)
        ->and((string) $report->produced)->toStartWith('3000');
});
