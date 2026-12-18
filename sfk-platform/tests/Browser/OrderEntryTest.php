<?php

/*
 * 04. 受注入力, the main thing staff come here to do: an order typed into the form is saved with its 注番 (BR-OR-01)
 * and shown on its record page.
 */

use App\Models\User;
use Modules\Core\Domain\Apps\AppAbility;
use Modules\MasterData\Models\Partner;
use Modules\Orders\Models\Order;

it('saves an order typed into the form and opens it with its 注番', function () {
    $user = User::factory()->create(['name' => '営業 一郎']);
    grantAbilities(openAppTo('order-entry', $user), [AppAbility::Create, AppAbility::Update]);
    openAppTo('partner-master', $user);   // 得意先 offers the 取引先 the user may see in 01 (security review 2026-11-14)
    $customer = Partner::query()->create(['name' => '株式会社テスト封筒', 'short_name' => 'テスト', 'is_customer' => true]);
    $this->actingAs($user);

    $page = chooseOption(visit('/erp/orders/create'), 'customer_id', 'テスト封筒', '株式会社テスト封筒')
        ->type('[id="form.product_name"]', '長3封筒 試験')
        ->type('[id="form.quantity"]', '5000')
        ->click('button:text-is("保存")')
        ->assertSee('sfk-0000001');

    $order = Order::query()->sole();
    expect($order->customer_id)->toBe($customer->id)
        ->and((string) $order->quantity)->toStartWith('5000')
        ->and($order->product_name)->toBe('長3封筒 試験')
        ->and($order->created_by)->toBe($user->id);
    $page->assertPathIs('/erp/orders/'.$order->getRouteKey())
        ->assertSee('株式会社テスト封筒')
        ->assertNoJavaScriptErrors();
});

it('keeps the form open with the legacy messages when 得意先 and 数量 are missing, saving nothing', function () {
    $user = User::factory()->create();
    grantAbilities(openAppTo('order-entry', $user), [AppAbility::Create]);
    $this->actingAs($user);

    visit('/erp/orders/create')
        ->type('[id="form.product_name"]', '長3封筒')
        ->click('button:text-is("保存")')
        ->assertSee('得意先（受注先）は必須項目です。')
        ->assertPathIs('/erp/orders/create');

    expect(Order::query()->count())->toBe(0);
});
