<?php

/*
 * はじめてご利用の方 (user 2026-12-11, rule PP-14): a 取引先 registers its own account with what it already has — its
 * 取引先コード and a recent 請求書 (得意先) or payment (仕入先); a new 取引先 with a 初回ログインコード an administrator
 * issued — then confirms its e-mail address with a 確認番号 and chooses the password.
 */

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Core\Application\Notifications\SystemNotification;
use Modules\MasterData\Filament\Resources\Partners\Pages\ViewPartner;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Application\PartnerRegistration;
use Modules\PartnerPortal\Domain\RegistrationInput;
use Modules\PartnerPortal\Domain\RegistrationMethod;
use Modules\PartnerPortal\Http\Controllers\PortalRegistrationController;
use Modules\PartnerPortal\Http\Controllers\StaffSignupLetterController;
use Modules\PartnerPortal\Models\PartnerAccount;
use Modules\PartnerPortal\Models\PartnerSignupCode;
use Modules\PartnerPortal\Notifications\RegistrationCodeMail;
use Modules\Purchasing\Models\Payment;
use Modules\Sales\Models\Invoice;

/** A published 請求書 of the customer: 5,000 + 10% = ¥5,500. */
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
        ->and(RegistrationInput::yen('¥137,654'))->toBe(137654)
        ->and(RegistrationInput::yen('１３７６５４円'))->toBe(137654)
        ->and(RegistrationInput::yen('abc'))->toBeNull()
        ->and(RegistrationInput::provingAmount(5500))->toBeTrue()
        ->and(RegistrationInput::provingAmount(100000))->toBeFalse()
        ->and(RegistrationInput::provingAmount(0))->toBeFalse()
        ->and(RegistrationInput::code('k7qm-3xtp ９wra'))->toBe('K7QM3XTP9WRA')
        ->and(RegistrationInput::formatCode('K7QM3XTP9WRA'))->toBe('K7QM-3XTP-9WRA')
        ->and(RegistrationInput::digits('１２３ ４５６'))->toBe('123456');

    $code = RegistrationInput::newCode();
    expect(strlen($code))->toBe(12)->and($code)->toMatch('/^[ABCDEFGHJKMNPQRSTUVWXYZ2-9]+$/');
});

it('registers an existing customer with its 取引先コード and a recent 請求書, then the e-mail and password (PP-14)', function () {
    $invoice = signupInvoice($this->alpha);

    $this->get('/partner/login')->assertOk()->assertSee('はじめてご利用の方')->assertSee(route('partner.signup'), false);
    $this->get('/partner/start')->assertOk()->assertSee(['当社からの請求書', '初回ログインコードのご案内', '当社からのお支払い（仕入先様）']);
    $this->get('/partner/start/invoice')->assertOk()->assertSee(['取引先コード', '請求書番号', '今回御請求額']);

    $this->post('/partner/start/invoice', ['partner_code' => ' c001 ', 'number' => 'No.'.$invoice->number, 'amount' => '¥5,500'])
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

it('never says which entry was wrong, and refuses old, unpublished and round 請求書 (PP-14)', function () {
    $invoice = signupInvoice($this->alpha);
    $old = signupInvoice($this->alpha, ['invoiced_on' => now()->subMonths(7)->toDateString()]);
    $draft = signupInvoice($this->alpha, ['send_status' => '未']);
    $round = Invoice::query()->create(['customer_id' => $this->alpha->id, 'invoiced_on' => now()->subMonth()->toDateString(), 'send_status' => '済', 'previous_amount' => 100000]);

    foreach ([
        ['C001', $invoice->number, '5501'],        // wrong amount
        ['C002', $invoice->number, '5500'],        // another 取引先's code
        ['C001', $old->number, '5500'],            // older than 6 months
        ['C001', $draft->number, '5500'],          // not published (PP-02)
        ['C001', $round->number, (string) $round->billed_total], // ¥100,000 proves nothing
    ] as [$code, $number, $amount]) {
        $this->from('/partner/start/invoice')->post('/partner/start/invoice', ['partner_code' => $code, 'number' => $number, 'amount' => $amount])
            ->assertRedirect('/partner/start/invoice')
            ->assertSessionHasErrors(['partner_code' => PortalRegistrationController::FAILED]);
    }
    expect(session()->has(PortalRegistrationController::SESSION))->toBeFalse();
});

it('slows wrong attempts down per 取引先コード — never a lock (PP-14)', function () {
    $invoice = signupInvoice($this->alpha);
    foreach (range(1, 5) as $try) {
        $this->post('/partner/start/invoice', ['partner_code' => 'C001', 'number' => $invoice->number, 'amount' => (string) (6000 + $try)])
            ->assertSessionHasErrors(['partner_code' => PortalRegistrationController::FAILED]);
    }
    // even the right figures wait now
    $this->post('/partner/start/invoice', ['partner_code' => 'C001', 'number' => $invoice->number, 'amount' => '5500'])
        ->assertSessionHasErrors(['partner_code' => PortalRegistrationController::SLOW_DOWN]);

    $this->travel(16)->minutes();
    $this->post('/partner/start/invoice', ['partner_code' => 'C001', 'number' => $invoice->number, 'amount' => '5500'])->assertRedirect('/partner/start/email');
});

it('opens only the first account of a 取引先 by 請求書 (PP-14)', function () {
    $invoice = signupInvoice($this->alpha);
    $existing = new PartnerAccount(['partner_id' => $this->alpha->id, 'name' => 'x', 'email' => 'first@alpha.example']);
    $existing->forceFill(['password' => 'secret-123', 'must_change_password' => false])->save();

    $this->post('/partner/start/invoice', ['partner_code' => 'C001', 'number' => $invoice->number, 'amount' => '5500'])
        ->assertSessionHasErrors(['partner_code' => PartnerRegistration::CLOSED]);
    expect(PartnerAccount::query()->count())->toBe(1);
});

it('registers a supplier with the date and amount of a payment of the company (PP-14)', function () {
    $payment = Payment::query()->create(['paid_on' => now()->subDays(10)->toDateString()]);
    $payment->lines()->create(['supplier_id' => $this->supplier->id, 'method' => '振込', 'amount' => 48_620]);

    $this->post('/partner/start/payment', ['partner_code' => 'S001', 'paid_on' => now()->subDays(11)->toDateString(), 'amount' => '48620'])
        ->assertSessionHasErrors(['partner_code' => PortalRegistrationController::FAILED]);
    // a customer's code does not prove a payment
    $this->post('/partner/start/payment', ['partner_code' => 'C001', 'paid_on' => now()->subDays(10)->toDateString(), 'amount' => '48620'])
        ->assertSessionHasErrors(['partner_code' => PortalRegistrationController::FAILED]);

    $this->post('/partner/start/payment', ['partner_code' => 'S001', 'paid_on' => now()->subDays(10)->toDateString(), 'amount' => '48,620'])
        ->assertRedirect('/partner/start/email');
    finishSignup($this, 'eigyo@kamiya.example')->assertRedirect('/partner');

    expect(PartnerAccount::query()->sole())
        ->partner_id->toBe($this->supplier->id)
        ->registered_via->toBe(RegistrationMethod::Payment);
});

it('issues a 初回ログインコード on the 取引先 page for a new 取引先: printable, once, 30 days, the one before revoked (PP-14)', function () {
    $this->actingAs($this->admin);
    $page = Livewire::test(ViewPartner::class, ['record' => $this->newcomer->getRouteKey()])
        ->set('recordTab', 'partner-portal')
        ->assertSee('初回ログインコードを発行');
    $page->callAction('partnerPortalIssueCode')->assertHasNoActionErrors()->assertNotified('初回ログインコードを発行しました');
    $first = session(StaffSignupLetterController::SESSION)['code'];

    $page->callAction('partnerPortalIssueCode');
    $code = session(StaffSignupLetterController::SESSION)['code'];
    expect($code)->not->toBe($first)
        ->and(PartnerSignupCode::query()->count())->toBe(2)
        ->and(PartnerSignupCode::query()->usable()->count())->toBe(1)
        ->and(PartnerSignupCode::query()->usable()->sole()->code_hash)->not->toContain($code);

    // the ご案内 for the post: only for the administrator who issued it, a few minutes
    $this->get(route('partner-portal.staff.signup-letter', $this->newcomer->id))->assertOk()
        ->assertSee(['新規商事株式会社 御中', 'C900', $code, route('partner.signup')]);
    $this->get(route('partner-portal.staff.signup-letter', $this->alpha->id))->assertNotFound();
    $this->post('/logout');

    // the customer: the revoked code does nothing, the new one opens the registration
    $this->post('/partner/start/code', ['partner_code' => 'C900', 'signup_code' => $first])
        ->assertSessionHasErrors(['partner_code' => PortalRegistrationController::FAILED]);
    $this->post('/partner/start/code', ['partner_code' => 'c900', 'signup_code' => mb_strtolower(str_replace('-', ' ', $code))])
        ->assertRedirect('/partner/start/email');
    finishSignup($this, 'info@newcomer.example')->assertRedirect('/partner');

    $account = PartnerAccount::query()->sole();
    expect($account->registered_via)->toBe(RegistrationMethod::Code)
        ->and(PartnerSignupCode::query()->whereNotNull('used_at')->sole()->used_by_account_id)->toBe($account->id);

    // used once
    $this->post('/partner/logout');
    $this->post('/partner/start/code', ['partner_code' => 'C900', 'signup_code' => $code])
        ->assertSessionHasErrors(['partner_code' => PortalRegistrationController::FAILED]);
});

it('lets a 初回ログインコード add one more person, and refuses it once expired (PP-14)', function () {
    $existing = new PartnerAccount(['partner_id' => $this->alpha->id, 'name' => 'x', 'email' => 'first@alpha.example']);
    $existing->forceFill(['password' => 'secret-123', 'must_change_password' => false])->save();
    $issued = app(PartnerRegistration::class)->issueCode($this->admin, $this->alpha);

    $this->post('/partner/start/code', ['partner_code' => 'C001', 'signup_code' => $issued['code']])->assertRedirect('/partner/start/email');
    finishSignup($this, 'second@alpha.example')->assertRedirect('/partner');
    expect(PartnerAccount::query()->where('partner_id', $this->alpha->id)->count())->toBe(2);

    $this->post('/partner/logout');
    $late = app(PartnerRegistration::class)->issueCode($this->admin, $this->beta);
    $this->travel(31)->days();
    $this->post('/partner/start/code', ['partner_code' => 'C002', 'signup_code' => $late['code']])
        ->assertSessionHasErrors(['partner_code' => PortalRegistrationController::FAILED]);
});

it('asks for the 確認番号 again after 5 wrong ones, and refuses an address already registered (PP-14)', function () {
    $invoice = signupInvoice($this->alpha);
    $other = new PartnerAccount(['partner_id' => $this->beta->id, 'name' => 'x', 'email' => 'taken@example.test']);
    $other->forceFill(['password' => 'secret-123', 'must_change_password' => false])->save();

    $this->post('/partner/start/invoice', ['partner_code' => 'C001', 'number' => $invoice->number, 'amount' => '5500'])->assertRedirect('/partner/start/email');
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

it('starts over after 30 minutes and never shows the steps to a signed-in 取引先 (PP-14)', function () {
    $invoice = signupInvoice($this->alpha);
    $this->post('/partner/start/invoice', ['partner_code' => 'C001', 'number' => $invoice->number, 'amount' => '5500'])->assertRedirect('/partner/start/email');
    $this->travel(31)->minutes();
    $this->get('/partner/start/email')->assertRedirect('/partner/start');
    $this->post('/partner/start/email', ['email' => 'keiri@alpha.example'])->assertRedirect('/partner/start');
    Notification::assertNothingSentTo(new AnonymousNotifiable);
});
