<?php

/*
 * The entry forms of the apps (user 2026-12-10: simple, clear, easy to fill; the legacy placement of the fields kept,
 * not a step-by-step entry): the create / edit pages of the apps that add their records on a page carry the page class
 * `sfk-form` (core::filament.form-styles: one sheet with a title band, section bands, 必須 tags — the look of the sheet
 * form the user showed) and the index of their sections (core::filament.form-index); the apps with a quick entry (08 日報, 14 事故報告, 16 申請, 17 安全衛生, 18 アルコール)
 * keep their forms as they are. Their record pages (user 2026-12-10: 「詳細」 more readable) share the sheet: page class
 * `sfk-detail` (core::filament.detail-styles: values as plain text on lines) under a band with the record's title.
 */

use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Analytics\Filament\Resources\SalesPlans\Pages\CreateSalesPlan;
use Modules\MasterData\Filament\Resources\Partners\Pages\ViewPartner;
use Modules\MasterData\Models\Partner;
use Modules\Orders\Filament\Resources\Orders\Pages\CreateOrder;
use Modules\Orders\Filament\Resources\Orders\Pages\ViewOrder;
use Modules\Orders\Models\Order;
use Modules\Production\Filament\Resources\DailyReports\Pages\EditDailyReport;
use Modules\Production\Filament\Resources\DailyReports\Pages\ViewDailyReport;

beforeEach(function () {
    Filament::setCurrentPanel('erp');
    $this->actingAs(User::factory()->superAdmin()->create());
});

it('draws the create / edit pages of the apps as entry forms, with the index of their sections', function () {
    expect((new CreateOrder)->isEntryForm())->toBeTrue()
        ->and((new CreateOrder)->getPageClasses())->toContain('sfk-form');

    $this->get('/erp/orders/create')->assertOk()
        ->assertSee('sfk-form', false)
        ->assertSee('class="sfk-form-index"', false)
        ->assertSeeInOrder(['sfk-form-index', 'sfk-form-head', '受注入力', '新規', '基本情報', '売上・納品'], false);
});

it('leaves the forms of the apps with a quick entry as they are', function () {
    expect((new EditDailyReport)->isEntryForm())->toBeFalse();
});

it('leaves out the ▼ of a legacy group heading on a form, where the groups do not fold', function () {
    Livewire::test(CreateSalesPlan::class)
        ->assertSeeInOrder(['計画値', '実績'])
        ->assertDontSee('▼ 計画値')
        ->assertDontSee('▼ 実績');
});

it('draws the record pages of the same apps as the readable sheet under the record\'s title', function () {
    $customer = Partner::query()->create(['name' => '株式会社シート', 'short_name' => 'シート', 'is_customer' => true]);
    $order = Order::query()->create(['customer_id' => $customer->id, 'quantity' => '1000']);

    expect((new ViewOrder)->isDetailPage())->toBeTrue()
        ->and((new ViewDailyReport)->isDetailPage())->toBeFalse();

    $this->get('/erp/orders/'.$order->getRouteKey())->assertOk()
        ->assertSee('sfk-detail', false)
        ->assertSeeInOrder(['class="sfk-record-head"', e($order->order_number), '基本情報'], false);

    // 01's profile is the record's head: no band above its sheet
    Livewire::test(ViewPartner::class, ['record' => $customer->getRouteKey()])
        ->assertDontSeeHtml('class="sfk-record-head"');
});
