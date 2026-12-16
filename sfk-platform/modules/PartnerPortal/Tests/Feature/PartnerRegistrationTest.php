<?php

/*
 * はじめてご利用の方 (user 2026-12-11, rule PP-14): a 取引先 registers its own account with what it already has — its
 * 取引先コード and the 請求書番号 of one of its 請求書 since January 2026 (the only way since 2026-12-12) — then confirms its e-mail address with a 確認番号 and
 * chooses the password.
 */

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Application\Notifications\SystemNotification;
use Modules\MasterData\Filament\Resources\Partners\Pages\ViewPartner;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Application\PartnerRegistration;
use Modules\PartnerPortal\Domain\RegistrationInput;
use Modules\PartnerPortal\Domain\RegistrationMethod;
use Modules\PartnerPortal\Http\Controllers\PortalRegistrationController;
use Modules\PartnerPortal\Models\PartnerAccount;
use Modules\PartnerPortal\Models\PartnerRegistrationLock;
use Modules\PartnerPortal\Notifications\RegistrationCodeMail;
use Modules\Sales\Models\Invoice;

/** A published 請求書 of the customer: 今回御買上額(税抜) ¥5,000 + 10% = ¥5,500. */
function signupInvoice(Partner $customer, array $attributes = []): Invoice
{
    $invoice = Invoice::query()->create(['customer_id' => $customer->id, 'invoiced_on' => now()->subMonth()->toDateString(), 'closing_day' => '末日', 'send_status' => '済', ...$attributes]);
    $invoice->lines()->create(['product_name' => '角2封筒', 'quantity' => '100', 'unit_price' => '50', 'amount' => 5000, 'tax_rate' => '10%']);
    $invoice->refreshTotals();

    return $invoice->refresh();
}

/** Steps 2 and 3: the 確認番号 that was mailed, the password; returns the response of step 3. */
function finishSignup(mixed $test, string $email = 'Keiri@Alpha.Example', string $password = 'portal-pass1'): mixed
{
    $test->post('/partner/start/email', ['email' => $email])->assertRedirect('/partner/start/confirm');
    $code = null;
    Notification::assertSentOnDemand(RegistrationCodeMail::class, function (RegistrationCodeMail $mail, array $channels, AnonymousNotifiable $to) use (&$code, $email): bool {
        $code = $mail->code;

        return $to->routes['mail'] === mb_strtolower($email);
    });

    return $test->post('/partner/start/confirm', ['code' => $code, 'password' => $password, 'password_confirmation' => $password]);
}

beforeEach(function () {
    Notification::fake();
    Filament::setCurrentPanel('erp');

    $this->alpha = Partner::query()->create(['name' => '株式会社アルファ', 'short_name' => 'アルファ', 'is_customer' => true, 'code' => 'C001']);
    $this->beta = Partner::query()->create(['name' => '株式会社ベータ', 'short_name' => 'ベータ', 'is_customer' => true, 'code' => 'C002']);
    $this->supplier = Partner::query()->create(['name' => '紙屋株式会社', 'short_name' => '紙屋', 'is_supplier' => true, 'code' => 'S001']);
    $this->newcomer = Partner::query()->create(['name' => '新規商事株式会社', 'short_name' => '新規商事', 'is_customer' => true, 'code' => 'C900']);
    $this->admin = User::factory()->admin()->create();
    openAppTo('partner-master', $this->admin);
});

it('reads what is typed forgivingly', function () {
    expect(RegistrationInput::partnerCode(' ｃ００１ '))->toBe('C001')
        ->and(RegistrationInput::documentNumber('No. ２０２６－００１２'))->toBe('2026-0012')
        ->and(RegistrationInput::yen('¥5,000'))->toBe(5000)
        ->and(RegistrationInput::yen('５０００円'))->toBe(5000)
        ->and(RegistrationInput::yen('abc'))->toBeNull()
        ->and(RegistrationInput::digits('１２３ ４５６'))->toBe('123456');
});

it('registers an existing customer with its 取引先コード and a recent 請求書, then the e-mail and password (PP-14)', function () {
    $invoice = signupInvoice($this->alpha);

    $this->get('/partner/login')->assertOk()->assertSee('新規登録')->assertDontSee('はじめてご利用の方')->assertSee(route('partner.signup'), false);
    // the 請求書 form opens at once (user 2026-12-12): 取引先コード, 請求書番号 and 今回御買上額（税抜）
    $this->get('/partner/start')->assertOk()->assertSee(['請求書で確認', '取引先コード', '請求書番号', '今回御買上額（税抜）'])
        ->assertDontSee(['今回御請求額', '初回ログインコードのご案内', '当社からのお支払い（仕入先様）']);

    $this->post('/partner/start', ['partner_code' => ' c001 ', 'number' => 'No.'.$invoice->number, 'amount' => '¥5,000'])
        ->assertRedirect('/partner/start/email');
    $this->get('/partner/start/email')->assertOk()->assertSee('株式会社アルファ 様');

    finishSignup($this)->assertRedirect('/partner');

    $account = PartnerAccount::query()->sole();
    expect($account->partner_id)->toBe($this->alpha->id)
        ->and($account->email)->toBe('keiri@alpha.example')
        ->and($account->registered_via)->toBe(RegistrationMethod::Invoice)
        ->and($account->registration_proof)->toBe('請求書 No.'.$invoice->number)
        ->and($account->must_change_password)->toBeFalse()
        ->and($account->email_verified_at)->not->toBeNull()
        ->and($account->can_view_billing)->toBeTrue();
    $this->assertAuthenticatedAs($account, 'partner');
    $this->get('/partner')->assertOk()->assertSee('登録が完了しました');

    // the administrators hear of it
    Notification::assertSentTo($this->admin, SystemNotification::class, fn (SystemNotification $notice): bool => str_contains(json_encode($notice->data, JSON_UNESCAPED_UNICODE), '株式会社アルファ が取引先ポータルに登録しました'));

    // next time: e-mail + password
    $this->post('/partner/logout');
    $this->post('/partner/login', ['email' => 'keiri@alpha.example', 'password' => 'portal-pass1'])->assertRedirect('/partner');
});

it('takes any 請求書 of the 取引先 since January 2026 with its 今回御買上額(税抜), sent or not, never saying which entry was wrong (PP-14)', function () {
    $unsent = signupInvoice($this->alpha, ['invoiced_on' => '2026-01-05', 'send_status' => '未', 'number' => '0001915']);
    $older = signupInvoice($this->alpha, ['invoiced_on' => '2025-12-31']);
    $other = signupInvoice($this->beta);
    expect($unsent->subtotal)->toBe(5000)->and($unsent->billed_total)->toBe(5500);

    foreach ([
        ['C002', $unsent->number, '5000'],   // another 取引先's code
        ['C001', $other->number, '5000'],    // another 取引先's 請求書
        ['C001', $older->number, '5000'],    // before January 2026
        ['C001', '9999999', '5000'],         // no such 請求書
        ['C001', '000', '5000'],             // nothing but zeros
        ['C001', $unsent->number, '5500'],   // 今回御請求額 (税込) is not 今回御買上額(税抜)
        ['C001', $unsent->number, '0'],      // 0 proves nothing
        ['C009', $unsent->number, '5000'],   // no such 取引先コード
    ] as [$code, $number, $amount]) {
        $this->from('/partner/start')->post('/partner/start', ['partner_code' => $code, 'number' => $number, 'amount' => $amount])
            ->assertRedirect('/partner/start')
            ->assertSessionHasErrors(['partner_code' => PortalRegistrationController::FAILED]);
        PartnerRegistrationLock::query()->delete(); // each case on its own (the lock is tested below)
    }
    expect(session()->has(PortalRegistrationController::SESSION))->toBeFalse();

    // January 2026, still 「未」, typed without its leading zeros and in 全角
    $this->post('/partner/start', ['partner_code' => 'C001', 'number' => '１９１５', 'amount' => '５，０００'])->assertRedirect('/partner/start/email');
    expect(app(PartnerRegistration::class)->byInvoice('C001', '0001915', '5000')?->proof)->toBe('請求書 No.0001915');
});

it('locks the 新規登録 of a 取引先 at the third wrong entry in a row until an administrator unlocks it (PP-14, user 2026-12-12)', function () {
    $invoice = signupInvoice($this->alpha);
    $right = ['partner_code' => 'C001', 'number' => $invoice->number, 'amount' => '5000'];

    // a passed 確認 starts the count again
    $this->post('/partner/start', [...$right, 'amount' => '5001'])->assertSessionHasErrors(['partner_code' => PortalRegistrationController::FAILED]);
    $this->post('/partner/start', $right)->assertRedirect('/partner/start/email');
    expect(PartnerRegistrationLock::query()->exists())->toBeFalse();

    $this->post('/partner/start', [...$right, 'amount' => '5001'])
        ->assertSessionHasErrors(['partner_code' => PortalRegistrationController::FAILED]);
    $this->post('/partner/start', [...$right, 'number' => '9999999'])
        ->assertSessionHasErrors(['partner_code' => PortalRegistrationController::FAILED.PartnerRegistration::LAST_TRY]);
    $this->post('/partner/start', [...$right, 'amount' => '5002'])
        ->assertSessionHasErrors(['partner_code' => PartnerRegistration::LOCKED]);

    // locked: the right entries too, and no other 取引先 is touched
    $this->post('/partner/start', $right)->assertSessionHasErrors(['partner_code' => PartnerRegistration::LOCKED]);
    expect(session()->has(PortalRegistrationController::SESSION))->toBeFalse()
        ->and(PartnerRegistrationLock::query()->sole())->partner_id->toBe($this->alpha->id)->locked_at->not->toBeNull();
    Notification::assertSentTo($this->admin, SystemNotification::class, fn (SystemNotification $notice): bool => str_contains(json_encode($notice->data, JSON_UNESCAPED_UNICODE), '株式会社アルファ の新規登録を停止しました'));

    // the administrator sees it on the 取引先's page and unlocks it
    $this->actingAs($this->admin);
    $page = Livewire::test(ViewPartner::class, ['record' => $this->alpha->getRouteKey()])
        ->set('recordTab', 'partner-portal')
        ->assertSee(['新規登録 ロック中', '新規登録のロックを解除']);
    $page->callAction('partnerPortalUnlockSignup')->assertNotified('新規登録のロックを解除しました');
    expect(PartnerRegistrationLock::query()->exists())->toBeFalse();
    Livewire::test(ViewPartner::class, ['record' => $this->alpha->getRouteKey()])
        ->set('recordTab', 'partner-portal')
        ->assertDontSee('新規登録 ロック中');
    $this->post('/logout');

    $this->post('/partner/start', $right)->assertRedirect('/partner/start/email');
});

it('lets only administrators unlock a 新規登録 (PP-14)', function () {
    $lock = PartnerRegistrationLock::query()->create(['partner_id' => $this->alpha->id]);
    $lock->forceFill(['failed_attempts' => 3, 'locked_at' => now()])->save();

    expect(fn () => app(PartnerRegistration::class)->unlock(User::factory()->create(), $this->alpha))->toThrow(ValidationException::class);
    expect(app(PartnerRegistration::class)->isLocked($this->alpha))->toBeTrue();
});

it('opens only the first account of a 取引先 by 請求書 (PP-14)', function () {
    $invoice = signupInvoice($this->alpha);
    $existing = new PartnerAccount(['partner_id' => $this->alpha->id, 'name' => 'x', 'email' => 'first@alpha.example']);
    $existing->forceFill(['password' => 'secret-123', 'must_change_password' => false])->save();

    $this->post('/partner/start', ['partner_code' => 'C001', 'number' => $invoice->number, 'amount' => '5000'])
        ->assertSessionHasErrors(['partner_code' => PartnerRegistration::CLOSED]);
    expect(PartnerAccount::query()->count())->toBe(1);
});

it('offers no お支払い or 初回ログインコード form at はじめてご利用の方 (user 2026-12-12)', function () {
    foreach (['/partner/start/payment', '/partner/start/code', '/partner/start/invoice'] as $removed) {
        $this->get($removed)->assertNotFound();
    }
    $this->post('/partner/start/code', ['partner_code' => 'C900', 'signup_code' => 'K7QM3XTP9WRA'])->assertNotFound();
    expect(session()->has(PortalRegistrationController::SESSION))->toBeFalse();
});

it('has no 初回ログインコード on the 取引先 page any more (user 2026-12-12)', function () {
    $this->actingAs($this->admin);
    Livewire::test(ViewPartner::class, ['record' => $this->newcomer->getRouteKey()])
        ->set('recordTab', 'partner-portal')
        ->assertSee('アカウントを追加')
        ->assertDontSee('初回ログインコード');
    $this->get('/partner-portal/signup-letter/'.$this->newcomer->id)->assertNotFound();
});

it('asks for the 確認番号 again after 5 wrong ones, and refuses an address already registered (PP-14)', function () {
    $invoice = signupInvoice($this->alpha);
    $other = new PartnerAccount(['partner_id' => $this->beta->id, 'name' => 'x', 'email' => 'taken@example.test']);
    $other->forceFill(['password' => 'secret-123', 'must_change_password' => false])->save();

    $this->post('/partner/start', ['partner_code' => 'C001', 'number' => $invoice->number, 'amount' => '5000'])->assertRedirect('/partner/start/email');
    $this->post('/partner/start/email', ['email' => 'taken@example.test'])->assertSessionHasErrors('email');

    $this->post('/partner/start/email', ['email' => 'keiri@alpha.example'])->assertRedirect('/partner/start/confirm');
    $this->get('/partner/start/confirm')->assertOk()->assertSee(['keiri@alpha.example', '株式会社アルファ 様', '確認番号をもう一度送る']);
    foreach (range(1, 4) as $try) {
        $this->post('/partner/start/confirm', ['code' => '000000', 'password' => 'portal-pass1', 'password_confirmation' => 'portal-pass1'])->assertSessionHasErrors('code');
    }
    $this->post('/partner/start/confirm', ['code' => '000000', 'password' => 'portal-pass1', 'password_confirmation' => 'portal-pass1'])
        ->assertRedirect('/partner/start/email');
    expect(PartnerAccount::query()->where('partner_id', $this->alpha->id)->exists())->toBeFalse();
});

it('offers 確認番号をもう一度送る under the address, and 会社を変更する back to the 請求書 (PP-14, user 2026-12-12)', function () {
    $invoice = signupInvoice($this->alpha);
    $this->post('/partner/start', ['partner_code' => 'C001', 'number' => $invoice->number, 'amount' => '5000'])->assertRedirect('/partner/start/email');
    $this->post('/partner/start/email', ['email' => 'keiri@alpha.example'])->assertRedirect('/partner/start/confirm');

    $this->get('/partner/start/confirm')->assertOk()
        ->assertSeeInOrder(['keiri@alpha.example', 'に確認番号を送りました。', '確認番号をもう一度送る', '確認番号（6桁）', '登録して利用をはじめる', '会社を変更する', 'メールアドレスを変更する'])
        ->assertSee('href="'.route('partner.signup').'"', false);

    // 会社を変更する: the 取引先 proved before no longer counts
    $this->get('/partner/start')->assertOk()->assertSee('請求書で確認');
    expect(session()->has(PortalRegistrationController::SESSION))->toBeFalse();
    $this->get('/partner/start/confirm')->assertRedirect('/partner/start');
});

it('starts over after 30 minutes and never shows the steps to a signed-in 取引先 (PP-14)', function () {
    $invoice = signupInvoice($this->alpha);
    $this->post('/partner/start', ['partner_code' => 'C001', 'number' => $invoice->number, 'amount' => '5000'])->assertRedirect('/partner/start/email');
    $this->travel(31)->minutes();
    $this->get('/partner/start/email')->assertRedirect('/partner/start');
    $this->post('/partner/start/email', ['email' => 'keiri@alpha.example'])->assertRedirect('/partner/start');
    Notification::assertNothingSentTo(new AnonymousNotifiable);
});
