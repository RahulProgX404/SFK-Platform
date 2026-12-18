<?php

/*
 * 取引先ポータル (docs/partner-portal.md): a customer signs in on a phone and sees only its own published 納品書
 * (PP-01, PP-02); another customer's document is not there, also not by its address.
 */

use Illuminate\Support\Facades\Storage;
use Modules\Core\Application\Files\Uploads;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Models\PartnerAccount;
use Modules\Sales\Models\DeliveryNote;

function browserDeliveryNote(Partner $customer, string $status = '未送済'): DeliveryNote
{
    $note = DeliveryNote::query()->create(['customer_id' => $customer->id, 'sold_on' => '2026-11-20', 'send_status' => $status]);
    $note->lines()->create(['product_name' => '長3封筒', 'quantity' => '1000', 'unit' => '枚', 'unit_price' => '10', 'amount' => 10000, 'tax_rate' => '10%']);
    $note->refreshTotals();

    return $note->refresh();
}

it('lets a customer sign in on a phone and see only its own published 納品書', function () {
    Storage::fake(Uploads::disk());
    $alpha = Partner::query()->create(['name' => '株式会社アルファ', 'short_name' => 'アルファ', 'is_customer' => true, 'code' => 'C001']);
    $beta = Partner::query()->create(['name' => '株式会社ベータ', 'short_name' => 'ベータ', 'is_customer' => true, 'code' => 'C002']);
    $account = new PartnerAccount(['partner_id' => $alpha->id, 'name' => '取引 太郎', 'email' => 'alpha@example.test']);
    $account->forceFill(['password' => 'Portal-1234', 'must_change_password' => false])->save();
    $own = browserDeliveryNote($alpha);
    $draft = browserDeliveryNote($alpha, '未');
    $other = browserDeliveryNote($beta);

    $page = visit('/partner/login')->on()->mobile()
        ->type('#email', 'alpha@example.test')
        ->type('#password', 'Portal-1234');
    // pressed through the page: Playwright's click does not report back after this full-page sign-in (SignInTest)
    $page->script("document.querySelector('button.pp-button[type=\"submit\"]').click()");

    $page->assertSee('株式会社アルファ')
        ->navigate('/partner/delivery-notes')
        ->assertSee($own->number)
        ->assertDontSee($draft->number)
        ->assertDontSee($other->number)
        ->assertNoJavaScriptErrors();

    $page->navigate('/partner/delivery-notes/'.$other->id)->assertDontSee('長3封筒')->assertSee('404');
});
