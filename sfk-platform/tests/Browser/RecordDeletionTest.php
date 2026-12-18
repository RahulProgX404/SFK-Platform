<?php

/*
 * Deleting a record from its page (Core AppViewRecord, RecordDeletion): 「…」 → 削除する asks twice, then the record is
 * gone; a record other records still use is never deleted and says what uses it.
 */

use App\Models\User;
use Modules\Core\Domain\Apps\AppAbility;
use Modules\MasterData\Models\Partner;
use Modules\Orders\Models\Order;

function deletingUser(string $appCode): User
{
    $user = User::factory()->create();
    grantAbilities(openAppTo($appCode, $user), [AppAbility::Delete]);

    return $user;
}

it('deletes an order only after both confirmations', function () {
    $this->actingAs(deletingUser('order-entry'));
    $order = Order::query()->create(['customer_id' => Partner::query()->create(['name' => '削除テスト商事', 'short_name' => '略称', 'is_customer' => true])->id, 'quantity' => '100']);

    $page = visit('/erp/orders/'.$order->getRouteKey())
        ->click('button[aria-label="その他の操作"]')
        ->click('.fi-dropdown-list-item:has-text("削除する")')
        ->assertSee('このレコードを削除しますか？')
        ->click('.fi-modal-window:has(h2:text-is("このレコードを削除しますか？")) .fi-modal-footer button:has-text("削除する")')
        ->assertSee('この操作は取り消せません。');

    expect(Order::query()->whereKey($order->id)->exists())->toBeTrue();   // the first 削除する deletes nothing yet

    $page->click('.fi-modal-window:has(h2:text-is("本当にこのレコードを削除しますか？")) .fi-modal-footer button:has-text("削除する")')
        ->assertPathIs('/erp/orders');
    expect(Order::query()->whereKey($order->id)->exists())->toBeFalse();
});

it('keeps an order when the second confirmation is cancelled', function () {
    $this->actingAs(deletingUser('order-entry'));
    $order = Order::query()->create(['customer_id' => Partner::query()->create(['name' => '取消テスト商事', 'short_name' => '略称', 'is_customer' => true])->id, 'quantity' => '100']);

    visit('/erp/orders/'.$order->getRouteKey())
        ->click('button[aria-label="その他の操作"]')
        ->click('.fi-dropdown-list-item:has-text("削除する")')
        ->click('.fi-modal-window:has(h2:text-is("このレコードを削除しますか？")) .fi-modal-footer button:has-text("削除する")')
        ->click('.fi-modal-window:has(h2:text-is("本当にこのレコードを削除しますか？")) .fi-modal-footer button:has-text("キャンセル")')
        ->assertPathIs('/erp/orders/'.$order->getRouteKey());

    expect(Order::query()->whereKey($order->id)->exists())->toBeTrue();
});

it('refuses to delete a 取引先 that an order still uses, saying so', function () {
    $this->actingAs(deletingUser('partner-master'));
    $partner = Partner::query()->create(['name' => '使用中商事', 'short_name' => '略称', 'is_customer' => true]);
    Order::query()->create(['customer_id' => $partner->id, 'quantity' => '100']);

    visit('/erp/partners/'.$partner->getRouteKey())
        ->click('button[aria-label="その他の操作"]')
        ->click('.fi-dropdown-list-item:has-text("削除する")')
        ->assertSee('削除できません');

    expect(Partner::query()->whereKey($partner->id)->exists())->toBeTrue();
});
