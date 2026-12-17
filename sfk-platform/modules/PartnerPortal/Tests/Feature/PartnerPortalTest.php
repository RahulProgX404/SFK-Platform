<?php

/*
 * 取引先ポータル (user 2026-12-08, docs/partner-portal.md): customers and suppliers sign in at /partner with accounts of
 * their own and see only their 取引先's 注文状況, published 納品書 / 請求書 (PP-01, PP-02), 入金状況 when the account may
 * see billing (PP-07), and one message chat with the company that any administrator answers (PP-05).
 */

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Application\Auth\LoginLock;
use Modules\Core\Application\Files\Uploads;
use Modules\Core\Application\Notifications\PulseChannels;
use Modules\Core\Application\Portal\PortalNoticePublisher;
use Modules\Core\Application\Portal\PortalNotices;
use Modules\Core\Domain\Portal\PortalNoticeAudience;
use Modules\Core\Http\Middleware\SignedOutElsewhere;
use Modules\Core\Models\PortalNotice;
use Modules\MasterData\Filament\Resources\Partners\Pages\ViewPartner;
use Modules\MasterData\Models\Partner;
use Modules\Orders\Models\Order;
use Modules\PartnerPortal\Application\PartnerAccounts;
use Modules\PartnerPortal\Application\PartnerMessaging;
use Modules\PartnerPortal\Application\PortalPulse;
use Modules\PartnerPortal\Domain\NoticeAudience;
use Modules\PartnerPortal\Domain\PartnerNotificationKind;
use Modules\PartnerPortal\Filament\Pages\PartnerPortalPage;
use Modules\PartnerPortal\Http\Controllers\PortalAuthController;
use Modules\PartnerPortal\Models\PartnerAccessLog;
use Modules\PartnerPortal\Models\PartnerAccount;
use Modules\PartnerPortal\Models\PartnerMessage;
use Modules\PartnerPortal\Models\PartnerNotice;
use Modules\PartnerPortal\Models\PartnerNotification;
use Modules\PartnerPortal\Models\PartnerThread;
use Modules\PartnerPortal\Notifications\PartnerNotificationMail;
use Modules\Purchasing\Models\PayableMonth;
use Modules\Sales\Models\DeliveryNote;
use Modules\Sales\Models\Invoice;

function portalAccount(Partner $partner, array $attributes = []): PartnerAccount
{
    $account = new PartnerAccount([
        'partner_id' => $partner->id,
        'name' => '取引 太郎',
        'email' => 'buyer'.$partner->id.'-'.uniqid().'@example.test',
        ...$attributes,
    ]);
    // a password the person chose (an administrator's would open only パスワードの変更)
    $account->forceFill(['password' => 'secret-123', 'must_change_password' => false])->save();

    return $account;
}

function portalDeliveryNote(Partner $customer, string $status = '未送済'): DeliveryNote
{
    $note = DeliveryNote::query()->create(['customer_id' => $customer->id, 'sold_on' => '2026-11-20', 'send_status' => $status]);
    $note->lines()->create(['product_name' => '長3封筒', 'quantity' => '1000', 'unit' => '枚', 'unit_price' => '10', 'amount' => 10000, 'tax_rate' => '10%']);
    $note->refreshTotals();

    return $note->refresh();
}

beforeEach(function () {
    // mails go to the array mailer (phpunit.xml); the 通知 rows are real
    Storage::fake(Uploads::disk());
    Filament::setCurrentPanel('erp');

    $this->alpha = Partner::query()->create(['name' => '株式会社アルファ', 'short_name' => 'アルファ', 'is_customer' => true, 'code' => 'C001', 'collection_month' => '翌月', 'collection_day' => '末日']);
    $this->beta = Partner::query()->create(['name' => '株式会社ベータ', 'short_name' => 'ベータ', 'is_customer' => true, 'code' => 'C002']);
    $this->supplier = Partner::query()->create(['name' => '紙屋株式会社', 'short_name' => '紙屋', 'is_supplier' => true, 'code' => 'S001']);

    $this->account = portalAccount($this->alpha);
    $this->admin = User::factory()->admin()->create();
    // the 取引先 page is an app screen: administrators need the app opened to them like everyone else
    openAppTo('partner-master', $this->admin);
});

it('keeps guests and the company\'s users out of the portal', function () {
    $this->get('/partner')->assertRedirect('/partner/login');
    $this->get('/partner/login')->assertOk()->assertSee('取引先ポータル')->assertSee('ログイン');

    // a signed-in employee is not a portal account (own guard)
    $this->actingAs($this->admin)->get('/partner')->assertRedirect('/partner/login');
});

it('signs in with e-mail and password, never a stopped account', function () {
    $this->post('/partner/login', ['email' => strtoupper($this->account->email), 'password' => 'secret-123'])->assertRedirect('/partner');
    $this->assertAuthenticatedAs($this->account, 'partner');
    expect(PartnerAccessLog::query()->where('action', PartnerAccessLog::LOGIN)->count())->toBe(1);

    $this->post('/partner/logout');
    $this->account->forceFill(['is_active' => false])->save();
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123'])->assertSessionHasErrors('email');
    $this->assertGuest('partner');
});

it('opens the portal after the sign-in, never a staff page the browser opened before (bug 2026-12-10)', function () {
    // a staff page opened while signed out remembers itself for the staff login — not for the portal's
    $this->get('/erp')->assertRedirect();
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123'])->assertRedirect('/partner');
    $this->get('/partner')->assertOk();
});

it('returns to the portal page asked for before the sign-in, and the staff login never goes there', function () {
    $this->get('/partner/invoices')->assertRedirect('/partner/login');
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123'])->assertRedirect('/partner/invoices');

    $this->post('/partner/logout');
    $this->get('/partner/orders')->assertRedirect('/partner/login');
    expect(session('url.intended'))->toBeNull();
});

it('signs out an account stopped while signed in', function () {
    $this->actingAs($this->account, 'partner')->get('/partner')->assertOk();

    $this->account->forceFill(['is_active' => false])->save();
    $this->get('/partner')->assertRedirect('/partner/login');
    $this->assertGuest('partner');
});

it('adds an account on the 取引先 page: the first password must be replaced at the first sign-in (user 2026-12-09)', function () {
    $this->actingAs($this->admin);
    Livewire::test(ViewPartner::class, ['record' => $this->beta->getRouteKey()])
        ->set('recordTab', 'partner-portal')
        ->assertSee('アカウントを追加')
        ->callAction('partnerPortalCreate', data: ['name' => '請求 花子', 'email' => 'Hanako@Example.test', 'password' => 'first-pass1', 'can_view_billing' => false])
        ->assertHasNoActionErrors()
        ->assertSee('hanako@example.test')
        ->assertSee('初回ログイン待ち');

    $account = PartnerAccount::query()->where('email', 'hanako@example.test')->sole();
    expect($account->partner_id)->toBe($this->beta->id)
        ->and($account->must_change_password)->toBeTrue()
        ->and($account->can_view_billing)->toBeFalse();

    auth('web')->logout();
    $this->post('/partner/login', ['email' => 'hanako@example.test', 'password' => 'first-pass1'])->assertRedirect('/partner/password/change');
    $this->get('/partner')->assertRedirect('/partner/password/change');
    $this->get('/partner/password/change')->assertOk()->assertSee('パスワードの変更');

    // the administrator's password is not kept
    $this->put('/partner/password/change', ['password' => 'first-pass1', 'password_confirmation' => 'first-pass1'])->assertSessionHasErrors('password');
    $this->put('/partner/password/change', ['password' => 'own-pass-22', 'password_confirmation' => 'own-pass-22'])->assertRedirect('/partner');

    expect($account->fresh()->must_change_password)->toBeFalse()
        ->and($account->fresh()->statusLabel())->toBe('利用中');
    $this->get('/partner')->assertOk();
});

it('generates the first password when the administrator leaves it blank, and resets it the same way', function () {
    $this->actingAs($this->admin);
    Livewire::test(ViewPartner::class, ['record' => $this->alpha->getRouteKey()])
        ->callAction('partnerPortalResetPassword', data: ['password' => ''], arguments: ['account' => $this->account->id])
        ->assertHasNoActionErrors()
        ->assertNotified();

    $account = $this->account->fresh();
    expect($account->must_change_password)->toBeTrue()
        ->and(Hash::check('secret-123', (string) $account->password))->toBeFalse();
});

it('lets only administrators manage accounts, only of the 取引先 they are on', function () {
    $employee = User::factory()->create();
    openAppTo('partner-master', $employee);

    expect(fn () => app(PartnerAccounts::class)->create($employee, ['partner_id' => $this->beta->id, 'name' => 'x', 'email' => 'x@example.test']))
        ->toThrow(ValidationException::class);

    $this->actingAs($employee);
    Livewire::test(ViewPartner::class, ['record' => $this->alpha->getRouteKey()])
        ->assertDontSee('取引先ポータル')
        ->assertActionHidden('partnerPortalCreate');

    // another 取引先's account cannot be reached from this page
    $this->actingAs($this->admin);
    Livewire::test(ViewPartner::class, ['record' => $this->beta->getRouteKey()])
        ->callAction('partnerPortalDelete', arguments: ['account' => $this->account->id])
        ->assertStatus(404);
    expect($this->account->fresh())->not->toBeNull();
});

it('locks an account after 5 wrong passwords in a row until an administrator unlocks it (user 2026-12-15)', function () {
    config(['partner-portal.company.phone' => '03-1234-5678']);
    $wrong = fn () => $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'wrong-pass1']);

    // each wrong try says how many are left
    foreach ([4, 3, 2, 1] as $left) {
        $wrong()->assertSessionHasErrors(['email' => PortalAuthController::FAILED.'あと'.$left.'回間違えるとログインできなくなります。']);
        expect($this->account->fresh()->locked_at)->toBeNull();
    }
    $wrong()->assertSessionHasErrors(['email' => PortalAuthController::lockedMessage()]);

    expect(PortalAuthController::lockedMessage())->toContain('5回')->toContain('白石封筒までご連絡ください')
        ->and($this->account->fresh()->locked_at)->not->toBeNull()
        ->and($this->account->fresh()->statusLabel())->toBe('ロック中')
        ->and($this->admin->notifications->filter(fn ($notification): bool => ($notification->data['kind'] ?? null) === LoginLock::NOTIFICATION)->count())->toBe(1)
        ->and((string) $this->admin->notifications->first()->data['body'])->toContain('5回');

    // not even the right password signs in; the page says to contact the company, with its number
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123'])->assertSessionHasErrors(['email' => PortalAuthController::lockedMessage()]);
    $this->assertGuest('partner');
    // the page as the redirect draws it (the test client keeps the session in memory, without its error bag)
    $login = fn (string $message): string => view('partner-portal::auth.login', ['errors' => (new ViewErrorBag)->put('default', new MessageBag(['email' => [$message]]))])->render();
    expect($login(PortalAuthController::lockedMessage()))
        ->toContain('pp-alert is-danger pp-auth-locked')->toContain(PortalAuthController::lockedMessage())->toContain('href="tel:0312345678"')
        ->not->toContain('id="email-error"')
        ->and($login(PortalAuthController::failedMessage(2)))
        ->toContain('id="email-error"')->toContain(PortalAuthController::failedMessage(2))->not->toContain('pp-auth-locked');

    $this->actingAs($this->admin);
    Livewire::test(ViewPartner::class, ['record' => $this->alpha->getRouteKey()])
        ->set('recordTab', 'partner-portal')
        ->assertSee('ロック中')
        ->callAction('partnerPortalUnlock', arguments: ['account' => $this->account->id])
        ->assertHasNoActionErrors();

    expect($this->account->fresh()->locked_at)->toBeNull()
        ->and($this->account->fresh()->failed_login_attempts)->toBe(0);
    auth('web')->logout();
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123'])->assertRedirect('/partner');
});

it('answers an unknown or stopped address like an account: the same count and lock (user 2026-12-15)', function () {
    $wrong = fn (string $email) => $this->post('/partner/login', ['email' => $email, 'password' => 'wrong-pass1']);

    foreach ([4, 3, 2, 1] as $left) {
        $wrong('nobody@example.test')->assertSessionHasErrors(['email' => PortalAuthController::failedMessage($left)]);
    }
    $wrong('nobody@example.test')->assertSessionHasErrors(['email' => PortalAuthController::lockedMessage()]);
    $wrong('NOBODY@example.test')->assertSessionHasErrors(['email' => PortalAuthController::lockedMessage()]);

    // a stopped account counts the same way and never tells the administrators
    $this->account->forceFill(['is_active' => false])->save();
    $wrong($this->account->email)->assertSessionHasErrors(['email' => PortalAuthController::failedMessage(4)]);
    expect($this->account->fresh()->failed_login_attempts)->toBe(0)
        ->and($this->admin->notifications()->count())->toBe(0);
    // its right password: not allowed, as before
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123'])->assertSessionHasErrors(['email' => PortalAuthController::NOT_ALLOWED]);
    $this->assertGuest('partner');
});

it('starts the count again after a successful sign-in', function () {
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'wrong-pass1']);
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'wrong-pass1']);
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123'])->assertRedirect('/partner');
    $this->post('/partner/logout');
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'wrong-pass1']);

    expect($this->account->fresh()->failed_login_attempts)->toBe(1)
        ->and($this->account->fresh()->locked_at)->toBeNull();
});

it('shows a 取引先 only its own published 納品書 (PP-01, PP-02)', function () {
    $own = portalDeliveryNote($this->alpha);
    $draft = portalDeliveryNote($this->alpha, '未');
    $other = portalDeliveryNote($this->beta);

    $this->actingAs($this->account, 'partner');
    $this->get('/partner/delivery-notes')->assertOk()
        ->assertSee($own->number)
        ->assertDontSee($draft->number)
        ->assertDontSee($other->number);

    $this->get('/partner/delivery-notes/'.$own->id)->assertOk()->assertSee('長3封筒')->assertSee('¥11,000');
    $this->get('/partner/delivery-notes/'.$draft->id)->assertNotFound();
    $this->get('/partner/delivery-notes/'.$other->id)->assertNotFound();
    $this->get('/partner/delivery-notes/'.$other->id.'/pdf')->assertNotFound();
});

it('downloads the PDF of a 納品書 and writes the access log', function () {
    $note = portalDeliveryNote($this->alpha);

    $response = $this->actingAs($this->account, 'partner')->get('/partner/delivery-notes/'.$note->id.'/pdf')->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and(substr((string) $response->getContent(), 0, 4))->toBe('%PDF')
        ->and(PartnerAccessLog::query()->where('action', PartnerAccessLog::DOWNLOAD)->value('partner_id'))->toBe($this->alpha->id);
});

it('exports the 納品書 as CSV with a BOM, cells that would be formulas defused', function () {
    $note = portalDeliveryNote($this->alpha);
    $note->lines()->first()->update(['product_name' => '=HYPERLINK("x")']);

    $csv = $this->actingAs($this->account, 'partner')->get('/partner/export/delivery-notes')->assertOk()->streamedContent();

    expect(str_starts_with($csv, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($csv)->toContain($note->number)
        ->and($csv)->toContain("'=HYPERLINK");
});

it('shows 請求書 and 入金状況 only to accounts that may see billing (PP-07)', function () {
    $invoice = Invoice::query()->create(['customer_id' => $this->alpha->id, 'invoiced_on' => '2026-10-31', 'closing_day' => '末日', 'send_status' => '済']);
    $invoice->lines()->create(['product_name' => '角2封筒', 'quantity' => '100', 'unit_price' => '50', 'amount' => 5000, 'tax_rate' => '10%']);
    $invoice->refreshTotals();
    Invoice::query()->create(['customer_id' => $this->alpha->id, 'invoiced_on' => '2026-11-30', 'send_status' => '未']);

    $this->actingAs($this->account, 'partner');
    $this->get('/partner/invoices')->assertOk()->assertSee($invoice->number);
    config(['partner-portal.invoice_payments_enabled' => true]); // 支払期限 is hidden for now
    $this->get('/partner/invoices/'.$invoice->id)->assertOk()->assertSee('2026年11月30日');
    config(['partner-portal.invoice_payments_enabled' => false]);
    $this->get('/partner')->assertSee('href="'.route('partner.invoices').'"', false);

    $limited = portalAccount($this->alpha, ['can_view_billing' => false]);
    $this->actingAs($limited, 'partner');
    $this->get('/partner/invoices')->assertNotFound();
    $this->get('/partner/invoices/'.$invoice->id.'/pdf')->assertNotFound();
    $this->get('/partner')->assertOk()->assertDontSee('href="'.route('partner.invoices').'"', false);
});

it('calls the page 請求書 and hides its payment columns and tabs for now (user 2026-12-11)', function () {
    $invoice = Invoice::query()->create(['customer_id' => $this->alpha->id, 'invoiced_on' => '2026-10-31', 'closing_day' => '末日', 'send_status' => '済']);
    $invoice->lines()->create(['product_name' => '角2封筒', 'quantity' => '100', 'unit_price' => '50', 'amount' => 5000, 'tax_rate' => '10%']);
    $invoice->refreshTotals();

    $this->actingAs($this->account, 'partner');
    // the menu and the ホーム button
    $this->get('/partner')->assertOk()
        ->assertSee('<span class="pp-home-tile-label">請求書</span>', false)
        ->assertSeeText('請求書')
        ->assertDontSee('お支払い状況');
    $this->get('/partner/invoices?filter=paid')->assertOk()
        ->assertSee(['<h1>請求書</h1>', $invoice->number, '今回御買上額', '今回御請求額', '¥5,500'], false)
        ->assertDontSee(['お支払済額', '残額', '支払期限', 'お支払い状況', '期限超過', '未払い', '支払済']);
    // a 請求書's page and the CSV too (user 2026-12-11); the 請求書's own figures stay
    $this->get('/partner/invoices/'.$invoice->id)->assertOk()
        ->assertSee(['>請求書</a>', '今回御請求額', '前回御請求額', '¥5,500'], false)
        ->assertDontSee(['お支払済額', '残額', '支払期限', '期限超過', 'お支払い履歴', '2026年11月30日']);
    $csv = (string) $this->get('/partner/export/invoices')->assertOk()->streamedContent();
    expect($csv)->toContain('今回御請求額')->not->toContain('支払期限')->not->toContain('お支払済額')->not->toContain('お支払い状況')->not->toContain('期限超過');

    // shown again with the switch
    config(['partner-portal.invoice_payments_enabled' => true]);
    $this->get('/partner/invoices')->assertOk()->assertSee(['お支払済額', '残額', '支払期限', 'お支払い状況', '期限超過', '未払い']);
    $this->get('/partner/invoices/'.$invoice->id)->assertOk()->assertSee(['お支払済額', '残額', '2026年11月30日', '期限超過']);
    expect((string) $this->get('/partner/export/invoices')->streamedContent())->toContain('今回御請求額,支払期限,お支払済額,お支払い状況');
    $this->get('/partner/invoices?filter=paid')->assertOk()->assertDontSee($invoice->number);
});

it('shows a customer its orders as 注文状況 steps, never another customer\'s', function () {
    config(['partner-portal.orders_enabled' => true]); // hidden for now (PP-13)
    $mine = Order::query()->create(['customer_id' => $this->alpha->id, 'quantity' => '1000', 'product_name' => '長3クラフト', 'status' => '製袋作業中']);
    $theirs = Order::query()->create(['customer_id' => $this->beta->id, 'quantity' => '500', 'product_name' => '角2白']);

    $this->actingAs($this->account, 'partner');
    $this->get('/partner/orders')->assertOk()->assertSee('長3クラフト')->assertSee('製造中')->assertDontSee('角2白')
        // the internal work step is never shown
        ->assertDontSee('製袋作業中');
    $this->get('/partner/orders/'.$mine->id)->assertOk()->assertSee($mine->order_number);
    $this->get('/partner/orders/'.$theirs->id)->assertNotFound();
});

it('keeps a supplier on its supplier pages', function () {
    $account = portalAccount($this->supplier);

    $this->actingAs($account, 'partner');
    $this->get('/partner')->assertOk()->assertSee('納品実績')->assertDontSee('注文状況');
    $this->get('/partner/purchases')->assertOk();
    $this->get('/partner/payments')->assertOk();
    $this->get('/partner/orders')->assertNotFound();
    $this->get('/partner/delivery-notes')->assertNotFound();
});

it('names the money from the 取引先\'s side: a customer\'s 買掛, a supplier\'s 売掛 (PP-12)', function () {
    $invoice = Invoice::query()->create(['customer_id' => $this->alpha->id, 'invoiced_on' => '2026-10-31', 'closing_day' => '末日', 'send_status' => '済']);
    $invoice->lines()->create(['product_name' => '角2封筒', 'quantity' => '100', 'unit_price' => '50', 'amount' => 5000, 'tax_rate' => '10%']);
    $invoice->refreshTotals();
    PayableMonth::query()->create(['supplier_id' => $this->supplier->id, 'year_month' => '2026-11', 'month_start' => '2026-11-01', 'closing_balance' => 6789]);

    $this->actingAs($this->account, 'partner');
    $this->get('/partner')->assertOk()->assertSee('href="'.route('partner.invoices').'"', false)->assertDontSee(['入金状況', '売掛']);
    config(['partner-portal.invoice_payments_enabled' => true]); // the payment columns are hidden for now
    $this->get('/partner/invoices')->assertOk()->assertSee(['お支払済額', 'お支払い状況'])->assertDontSee(['未入金', '一部入金', '入金済']);
    expect($this->get('/partner/export/invoices')->assertOk()->streamedContent())->toContain('お支払済額,お支払い状況');

    $this->actingAs(portalAccount($this->supplier), 'partner');
    $this->get('/partner')->assertOk()->assertSee('入金状況')->assertDontSee(['お支払い状況', '買掛']);
    $this->get('/partner/payments')->assertOk()->assertSee(['入金履歴', '月別の売掛残高', '当月売掛残高', '¥6,789']);
    expect($this->get('/partner/export/payments')->assertOk()->streamedContent())->toContain('入金日,金種,入金額');
});

it('keeps ホーム simple: the company\'s name, the latest 10 お知らせ as links with their date, the messages button — no figures (PP-13)', function () {
    foreach (range(1, 12) as $day) {
        PartnerNotice::query()->create(['title' => 'お知らせ'.$day.'号', 'body' => '<p>本文'.$day.'</p>', 'audience' => NoticeAudience::All->value,
            'published_at' => now()->subDays(13 - $day), 'is_important' => $day === 12]);
    }
    $latest = PartnerNotice::query()->where('title', 'お知らせ12号')->sole();

    $this->actingAs($this->account, 'partner');
    $home = $this->get('/partner')->assertOk()
        // the company in place of the person (header, greeting)
        ->assertSee('株式会社アルファ 様')
        ->assertDontSee('取引 太郎')
        // 10 newest, newest first: date + title as a link to the notice
        ->assertSeeInOrder(['お知らせ12号', 'お知らせ11号', 'お知らせ3号'])
        ->assertDontSee('お知らせ2号')
        ->assertSee([$latest->published_at->format('Y年n月j日'), 'すべてのお知らせを見る', '重要'])
        // one third: a big button per page — メッセージ, 納品書, 請求書 (user 2026-12-11)
        ->assertSeeInOrder(['class="pp-home-tiles"', 'href="'.route('partner.messages').'" class="pp-home-tile"', 'href="'.route('partner.delivery-notes').'" class="pp-home-tile"', 'href="'.route('partner.invoices').'" class="pp-home-tile"'], false)
        ->assertSee('href="'.route('partner.notices.show', $latest->id).'" class="pp-home-link"', false)
        // no figures and no cards of orders or documents
        ->assertDontSee(['未払いのご請求', '買掛残高', '進行中のご注文', '最近の納品書', '今月の納品書', 'pp-stat'], false);
    expect(substr_count((string) $home->getContent(), 'class="pp-home-link"'))->toBe(10);

    // the new messages are counted on the メッセージ button
    $messaging = app(PartnerMessaging::class);
    $messaging->sendFromStaff($this->admin, $messaging->threadFor($this->alpha->id), 'ご確認ください。', null);
    $this->get('/partner')->assertOk()->assertSee('class="pp-home-tile-count" data-badge="messages" title="新着メッセージ" >1</span>', false);

    // without 請求・支払情報を表示 no 請求書 button
    $this->actingAs(portalAccount($this->alpha, ['can_view_billing' => false]), 'partner')->get('/partner')->assertOk()
        ->assertSee('href="'.route('partner.delivery-notes').'" class="pp-home-tile"', false)
        ->assertDontSee('href="'.route('partner.invoices').'" class="pp-home-tile"', false);
    $this->actingAs($this->account, 'partner');

    // the title opens the notice, with the way back
    $this->get(route('partner.notices.show', $latest->id))->assertOk()->assertSee(['お知らせ12号', '本文12', 'ホームに戻る', 'お知らせの一覧を見る']);
    $this->get('/partner/messages')->assertOk();
});

it('has no 取引明細 and hides 注文状況 for now: no menu, 404, no 注文状況 通知 (PP-13)', function () {
    $order = Order::query()->create(['customer_id' => $this->alpha->id, 'quantity' => '1000', 'product_name' => '長3クラフト', 'status' => '断裁作業中']);

    $this->actingAs($this->account, 'partner');
    $this->get('/partner')->assertOk()->assertDontSee(['取引明細', '注文状況']);
    $this->get('/partner/statement')->assertNotFound();
    $this->get('/partner/orders')->assertNotFound();
    $this->get('/partner/orders/'.$order->id)->assertNotFound();

    $this->actingAs($this->admin); // the company moves the job forward
    $order->update(['status' => '作業完了']);
    expect(PartnerNotification::query()->where('kind', PartnerNotificationKind::OrderStatus->value)->count())->toBe(0);

    // shown again with the switch
    config(['partner-portal.orders_enabled' => true]);
    $this->actingAs($this->account, 'partner')->get('/partner')->assertSee('注文状況');
    $this->get('/partner/orders')->assertOk()->assertSee('長3クラフト');
});

it('shows no person\'s name of the 取引先: header, account settings, messages, e-mail (PP-13)', function () {
    $this->actingAs($this->account, 'partner')->postJson('/partner/messages', ['body' => '見積をお願いします。'])
        ->assertOk()->assertJsonPath('messages.0.author', '株式会社アルファ');

    $this->get('/partner/messages')->assertOk()->assertSee(['株式会社アルファ', '見積をお願いします。'])->assertDontSee('取引 太郎');
    $this->get('/partner/account')->assertOk()->assertSee($this->account->email)->assertDontSee(['取引 太郎', '氏名']);
    $this->put('/partner/account', ['email_notifications' => '1'])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->account->fresh()->name)->toBe('取引 太郎'); // kept for the staff side

    $mail = (new PartnerNotificationMail('件名', '本文', null))->toMail($this->account);
    expect((string) $mail->render())->toContain('株式会社アルファ 様')->not->toContain('取引 太郎');
});

it('draws every page of a customer', function (string $path) {
    $this->actingAs($this->account, 'partner')->get($path)->assertOk();
})->with(['/partner', '/partner/delivery-notes', '/partner/invoices', '/partner/messages', '/partner/notices', '/partner/notifications', '/partner/account']);

it('sends a 取引先\'s message to the administrators, and their reply back (PP-05)', function () {
    $this->actingAs($this->account, 'partner')
        ->postJson('/partner/messages', ['body' => '納期を確認させてください。'])
        ->assertOk()
        ->assertJsonPath('messages.0.mine', true);

    $thread = PartnerThread::query()->sole();
    expect($thread->awaitsReply())->toBeTrue()
        ->and(PartnerMessaging::awaitingCount())->toBe(1)
        ->and($this->admin->notifications()->count())->toBe(1)
        ->and((string) $this->admin->notifications()->first()->data['title'])->toContain('株式会社アルファ');

    // any administrator answers from 取引先ポータル
    $this->actingAs($this->admin);
    Livewire::test(PartnerPortalPage::class, ['thread' => $thread->id])
        ->assertSee('納期を確認させてください。')
        ->set('reply', '明日出荷予定です。')
        ->call('sendReply')
        ->assertHasNoErrors();

    expect($thread->fresh()->awaitsReply())->toBeFalse()
        ->and(PartnerMessaging::awaitingCount())->toBe(0)
        ->and(PartnerNotification::query()->where('partner_account_id', $this->account->id)->where('kind', PartnerNotificationKind::Message->value)->count())->toBe(1);

    $this->actingAs($this->account, 'partner')->get('/partner/messages')->assertOk()->assertSee('明日出荷予定です。');
    expect($thread->fresh()->isUnreadByPartner())->toBeFalse();
});

it('keeps the files of a chat to its own 取引先', function () {
    $this->actingAs($this->account, 'partner')
        ->post('/partner/messages', ['file' => UploadedFile::fake()->create('仕様書.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertOk();
    $message = PartnerMessage::query()->sole();

    $this->get('/partner/messages/files/'.$message->id)->assertOk();
    $this->actingAs(portalAccount($this->beta), 'partner')->get('/partner/messages/files/'.$message->id)->assertNotFound();
    $this->actingAs(User::factory()->create())->get('/partner-portal/files/'.$message->id)->assertNotFound();
    $this->actingAs($this->admin)->get('/partner-portal/files/'.$message->id)->assertOk();
});

it('refuses files of other kinds', function () {
    $this->actingAs($this->account, 'partner')
        ->postJson('/partner/messages', ['file' => UploadedFile::fake()->create('tool.exe', 10)])
        ->assertUnprocessable();

    expect(PartnerMessage::query()->count())->toBe(0);
});

it('lets only administrators open 取引先ポータル in /erp', function () {
    $this->actingAs(User::factory()->create());
    Livewire::test(PartnerPortalPage::class)->assertForbidden();

    $this->actingAs($this->admin);
    Livewire::test(PartnerPortalPage::class)->assertOk()->set('tab', 'accounts')->assertSee($this->account->email);
});

it('publishes a notice to its audience with a 通知 (PP-06)', function () {
    $supplierAccount = portalAccount($this->supplier);

    $this->actingAs($this->admin);
    Livewire::test(PartnerPortalPage::class)
        ->callAction('createNotice', data: ['title' => '年末年始の営業', 'body' => '<p>12/29〜1/4は休業です。</p>', 'audience' => NoticeAudience::Customers->value, 'published_at' => now()->subMinute()->format('Y-m-d H:i:s'), 'is_important' => true])
        ->assertHasNoActionErrors();

    $notice = PartnerNotice::query()->sole();
    expect($notice->notified_at)->not->toBeNull()
        ->and(PartnerNotification::query()->where('partner_account_id', $this->account->id)->count())->toBe(1)
        ->and(PartnerNotification::query()->where('partner_account_id', $supplierAccount->id)->count())->toBe(0);

    $this->actingAs($this->account, 'partner')->get('/partner')->assertSeeInOrder(['重要', '年末年始の営業']);
    $this->get('/partner/notices/'.$notice->id)->assertOk()->assertSee('12/29〜1/4は休業です。');
    $this->actingAs($supplierAccount, 'partner')->get('/partner/notices/'.$notice->id)->assertNotFound();
});

it('signs in to one side at a time: staff and 取引先 log out before the other login opens (user 2026-12-10)', function () {
    // signed in as staff: /partner/login sends to /portal, also its form
    $this->actingAs($this->admin)->get('/partner/login')->assertRedirect('/portal')->assertSessionHas('status', SignedOutElsewhere::MESSAGE);
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123'])->assertRedirect('/portal');
    $this->assertGuest('partner');

    Auth::guard('web')->logout();
    $this->get('/partner/login')->assertOk();

    // signed in to the portal: the staff's login pages send to /partner
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123'])->assertRedirect('/partner');
    $this->get('/login')->assertRedirect('/partner');
    $this->post('/login/admin', ['email' => $this->admin->email, 'password' => 'password'])->assertRedirect('/partner');
    $this->assertGuest('web');

    $this->post('/partner/logout');
    $this->get('/login')->assertOk();
});

it('shows a 共通管理 お知らせ by its 公開先: 社内 on /portal, 取引先 on the portal, 全員 on both (user 2026-12-10)', function () {
    $company = PortalNotice::query()->create(['title' => '社内向けのお知らせ', 'audience' => PortalNoticeAudience::Company, 'published_at' => now()->subHour()]);
    $partners = PortalNotice::query()->create(['title' => '取引先向けのお知らせ', 'body' => '<p>配送日の変更</p>', 'audience' => PortalNoticeAudience::Partners, 'published_at' => now()->subHour()]);
    PortalNotice::query()->create(['title' => '全員へのお知らせ', 'audience' => PortalNoticeAudience::Everyone, 'published_at' => now()->subHour()]);
    PortalNotice::query()->create(['title' => '来月のお知らせ', 'audience' => PortalNoticeAudience::Partners, 'published_at' => now()->addMonth()]);

    expect(array_column(PortalNotices::visible(), 'title'))->toEqualCanonicalizing(['社内向けのお知らせ', '全員へのお知らせ']);

    $this->actingAs($this->account, 'partner')->get('/partner/notices')->assertOk()
        ->assertSee('取引先向けのお知らせ')->assertSee('全員へのお知らせ')
        ->assertDontSee('社内向けのお知らせ')->assertDontSee('来月のお知らせ');
    $this->get('/partner')->assertSee('取引先向けのお知らせ');
    $this->get('/partner/notices/company/'.$partners->id)->assertOk()->assertSee('配送日の変更');
    $this->get('/partner/notices/company/'.$company->id)->assertNotFound();
});

it('opens お知らせ after the sign-in while one is 未読, with no count on the menu (user 2026-12-10/16)', function () {
    $login = fn () => $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123']);

    // no notice: the home page; the menu never carries a count (user 2026-12-16)
    $login()->assertRedirect('/partner');
    expect($this->get('/partner')->getContent())->not->toContain('pp-count');
    $this->getJson('/partner/badges')->assertJson(['notices' => 0]);
    $this->post('/partner/logout');

    $everyone = PortalNotice::query()->create(['title' => '全員へのお知らせ', 'audience' => PortalNoticeAudience::Everyone, 'published_at' => now()->subMinute()]);
    $own = PartnerNotice::query()->create(['title' => '出荷のお知らせ', 'audience' => NoticeAudience::Customers]);
    // not for this customer: the company only, suppliers only
    PortalNotice::query()->create(['title' => '社内', 'audience' => PortalNoticeAudience::Company]);
    PartnerNotice::query()->create(['title' => '仕入先のみ', 'audience' => NoticeAudience::Suppliers]);

    $login()->assertRedirect('/partner/notices');
    $page = $this->get('/partner/notices')->assertOk()->assertSee('未読')->assertSee('すべて既読にする');
    expect($page->getContent())->not->toContain('pp-count');
    $this->getJson('/partner/badges')->assertJson(['notices' => 2]);

    // opening one reads it; the count (ホーム's お知らせ card) follows
    $this->get('/partner/notices/'.$own->id)->assertOk();
    $this->getJson('/partner/badges')->assertJson(['notices' => 1]);
    $this->post('/partner/logout');
    $login()->assertRedirect('/partner/notices');

    $this->get('/partner/notices/company/'.$everyone->id)->assertOk();
    $this->getJson('/partner/badges')->assertJson(['notices' => 0]);
    $this->post('/partner/logout');
    $login()->assertRedirect('/partner');

    // すべて既読にする
    PartnerNotice::query()->create(['title' => '次のお知らせ', 'audience' => NoticeAudience::All]);
    $this->getJson('/partner/badges')->assertJson(['notices' => 1]);
    $this->post('/partner/notices/read')->assertRedirect();
    $this->getJson('/partner/badges')->assertJson(['notices' => 0]);
});

it('tells the people of its 公開先 when a 共通管理 お知らせ is published, once (user 2026-12-10)', function () {
    $employee = User::factory()->create();
    $supplierAccount = portalAccount($this->supplier);
    $this->actingAs($this->admin);

    $staffTold = fn (User $user): int => $user->notifications()->where('data->kind', PortalNoticePublisher::NOTIFICATION)->count();
    $partnerTold = fn (PartnerAccount $account): int => PartnerNotification::query()->where('partner_account_id', $account->id)->where('kind', PartnerNotificationKind::Notice->value)->count();

    // 社内: every employee but its writer, no 取引先
    $company = PortalNotice::query()->create(['title' => '社内向け', 'audience' => PortalNoticeAudience::Company]);
    expect($staffTold($employee))->toBe(1)->and($staffTold($this->admin))->toBe(0)
        ->and($partnerTold($this->account))->toBe(0)->and($company->fresh()->notified_at)->not->toBeNull();

    // 取引先: every 取引先's people (customers and suppliers), no employee
    $partners = PortalNotice::query()->create(['title' => '取引先向け', 'audience' => PortalNoticeAudience::Partners, 'is_important' => true]);
    expect($staffTold($employee))->toBe(1)
        ->and($partnerTold($this->account))->toBe(1)->and($partnerTold($supplierAccount))->toBe(1)
        ->and(PartnerNotification::query()->where('partner_account_id', $this->account->id)->value('title'))->toBe('【重要】お知らせ: 取引先向け')
        ->and(PartnerNotification::query()->where('partner_account_id', $this->account->id)->value('url'))->toBe(route('partner.notices.company', $partners));

    // 全員: both; saving it again tells no one twice
    $everyone = PortalNotice::query()->create(['title' => '全員へ', 'audience' => PortalNoticeAudience::Everyone]);
    $everyone->update(['title' => '全員へ（訂正）']);
    expect($staffTold($employee))->toBe(2)->and($partnerTold($this->account))->toBe(2);

    // a later 掲載開始: told by the scheduler once it has come
    $later = PortalNotice::query()->create(['title' => '来週', 'audience' => PortalNoticeAudience::Everyone, 'published_at' => now()->addWeek()]);
    $this->artisan('core:portal-notices')->assertSuccessful();
    expect($staffTold($employee))->toBe(2)->and($later->fresh()->notified_at)->toBeNull();

    $this->travel(8)->days();
    $this->artisan('core:portal-notices')->assertSuccessful();
    $this->artisan('core:portal-notices')->assertSuccessful();
    expect($staffTold($employee))->toBe(3)->and($partnerTold($this->account))->toBe(3)->and($partnerTold($supplierAccount))->toBe(3);

    $commands = collect(app(Schedule::class)->events())->map(fn ($event): string => $event->command.' '.$event->expression)->implode("\n");
    expect($commands)->toContain('core:portal-notices */5 * * * *');
});

it('shows the company\'s new messages on the メッセージ icon only — not on the menu, the bell or the 通知 list (user 2026-12-10/16)', function () {
    $thread = app(PartnerMessaging::class)->sendFromPartner($this->account, '見積をお願いします', null)->thread;
    foreach (['承知しました', '本日中にお送りします', '送付しました'] as $text) {
        $this->travel(1)->seconds();
        app(PartnerMessaging::class)->sendFromStaff($this->admin, $thread->fresh(), $text, null);
    }

    $this->actingAs($this->account, 'partner')->getJson('/partner/badges')->assertJson(['messages' => 3]);
    $html = (string) $this->get('/partner')->getContent();
    expect($html)->toMatch('/class="pp-dot" data-badge="messages"\s*>3</')
        ->not->toContain('pp-count')
        // the bell: nothing, though the e-mail 通知 of the message was written
        ->toMatch('/class="pp-icon-button is-bell"[^>]*data-news="0"/')
        ->toMatch('/class="pp-dot" data-badge="notifications"\s+hidden\s*>0</')
        ->and(PartnerNotification::query()->where('partner_account_id', $this->account->id)->where('kind', PartnerNotificationKind::Message->value)->count())->toBe(1);
    $this->getJson('/partner/badges')->assertJson(['notifications' => 0]);
    $this->get('/partner/notifications')->assertOk()->assertDontSee('からメッセージが届きました');

    $this->get('/partner/messages')->assertOk();
    $this->getJson('/partner/badges')->assertJson(['messages' => 0]);

    $this->travel(1)->seconds();
    app(PartnerMessaging::class)->sendFromStaff($this->admin, $thread->fresh(), 'ご確認ください', null);
    $this->getJson('/partner/badges')->assertJson(['messages' => 1]);
});

it('lists the 取引先\'s chats under the メッセージ icon of /erp for administrators, counted with 社内メッセージ (user 2026-12-10)', function () {
    app(PartnerMessaging::class)->sendFromPartner($this->account, '納期を教えてください', null);
    app(PartnerMessaging::class)->sendFromPartner(portalAccount($this->beta), '見積をお願いします', null);

    // administrators: one icon, a menu of 社内メッセージ and 取引先メッセージ (2 返信待ち), the badge counting them
    grantDashboards($this->admin, 'erp');
    $html = $this->actingAs($this->admin)->get('/erp')->assertOk()->getContent();
    expect($html)->toContain('data-sfk-messages-trigger')
        ->toContain('社内メッセージ')
        ->toContain('取引先メッセージ')
        ->toContain(PartnerPortalPage::getUrl(['tab' => 'messages'], panel: 'erp'))
        ->toMatch('/data-sfk-message-source="partners" data-count="2"\s*>2</')
        ->toContain('data-pulses="pp"');
    $this->getJson('/core/message-sources')->assertExactJson(['partners' => 2]);
    expect(PulseChannels::read($this->admin->id))->toHaveKey('pp');

    // answered: the count follows
    $thread = PartnerThread::query()->where('partner_id', $this->alpha->id)->sole();
    app(PartnerMessaging::class)->sendFromStaff($this->admin, $thread, '来週お届けします', null);
    $this->getJson('/core/message-sources')->assertExactJson(['partners' => 1]);

    // employees: the messenger's own link, nothing of the 取引先
    $employee = grantDashboards(User::factory()->create(), 'erp');
    $html = $this->actingAs($employee)->get('/erp')->assertOk()->getContent();
    expect($html)->toContain('data-sfk-messages-link')->not->toContain('data-sfk-messages-trigger')->not->toContain('取引先メッセージ');
    $this->getJson('/core/message-sources')->assertExactJson([]);
});

it('counts the new 納品書 and 請求書 on ホーム\'s buttons until each is opened (user 2026-12-15)', function () {
    $first = portalDeliveryNote($this->alpha, '未');
    $second = portalDeliveryNote($this->alpha, '未');
    $first->update(['send_status' => '未送済']);
    $second->update(['send_status' => '未送済']);
    $invoice = Invoice::query()->create(['customer_id' => $this->alpha->id, 'invoiced_on' => '2026-11-30', 'send_status' => '未送済', 'billed_total' => 11000]);

    $this->actingAs($this->account, 'partner');
    $home = (string) $this->get('/partner')->assertOk()->getContent();
    expect($home)->toMatch('/data-badge="delivery-notes" title="未読の納品書"\s*>2</')
        ->toMatch('/data-badge="invoices" title="未読の請求書"\s*>1</')
        // the bell counts them too, from the same query
        ->toMatch('/class="pp-dot" data-badge="notifications"\s*>3</');
    $this->getJson('/partner/badges')->assertJson(['delivery_notes' => 2, 'invoices' => 1, 'notifications' => 3]);

    // the list marks them; opening one (its page or PDF) reads it
    $this->get('/partner/delivery-notes')->assertOk()->assertSee('未読');
    $this->get(route('partner.delivery-notes.show', $first->id))->assertOk();
    $this->getJson('/partner/badges')->assertJson(['delivery_notes' => 1, 'invoices' => 1, 'notifications' => 2]);
    $this->get(route('partner.delivery-notes.pdf', $second->id))->assertOk();
    $this->get(route('partner.invoices.show', $invoice->id))->assertOk();
    $this->getJson('/partner/badges')->assertJson(['delivery_notes' => 0, 'invoices' => 0, 'notifications' => 0]);
    $this->get('/partner/delivery-notes')->assertOk()->assertDontSee('未読');
    expect((string) $this->get('/partner')->getContent())->toMatch('/data-badge="delivery-notes" title="未読の納品書"\s*hidden\s*>0</');

    // an account without 請求・支払情報を表示 gets no 請求書 count
    $this->actingAs(portalAccount($this->alpha, ['can_view_billing' => false]), 'partner')->getJson('/partner/badges')->assertJson(['invoices' => 0]);
});

it('highlights the 未読 お知らせ on ホーム (user 2026-12-15)', function () {
    $read = PartnerNotice::query()->create(['title' => '既読のお知らせ', 'audience' => NoticeAudience::All->value, 'published_at' => now()->subDays(2)]);
    PartnerNotice::query()->create(['title' => '新しいお知らせ', 'audience' => NoticeAudience::All->value, 'published_at' => now()->subDay()]);

    $this->actingAs($this->account, 'partner')->get(route('partner.notices.show', $read->id))->assertOk();
    $html = (string) $this->get('/partner')->assertOk()->getContent();

    expect($html)->toMatch('/<li class="is-unread"[^>]*>\s*<time[^>]*>[^<]*<\/time>\s*<span class="pp-home-title">\s*<a[^>]*>新しいお知らせ/')
        ->not->toMatch('/<li class="is-unread"[^>]*>\s*<time[^>]*>[^<]*<\/time>\s*<span class="pp-home-title">\s*<a[^>]*>既読のお知らせ/');
});

it('shows ホーム in pictures that act out their page, with no hand, and glows only for what is new (user 2026-12-15/16)', function () {
    // the page as the 取引先 sees it; records made in between are made as staff (created_by is a user)
    $page = function (): string {
        $html = (string) $this->actingAs($this->account, 'partner')->get('/partner')->assertOk()->getContent();
        auth()->shouldUse('web');

        return $html;
    };
    $tiles = function (string $html): array {
        preg_match_all('/<a href="[^"]*" class="pp-home-tile"[^>]*>.*?<\/a>/s', $html, $found);

        return $found[0];
    };
    $card = fn (string $html): string => preg_match('/<section class="pp-card pp-home-card is-notices"[^>]*>/', $html, $found) ? $found[0] : '';

    // each picture moves in its turn; nothing new: no card glows (data-news="0")
    $quiet = $page();
    $buttons = $tiles($quiet);
    expect($buttons)->toHaveCount(3)
        ->and($buttons[0])->toContain('is-message')->toContain('pp-ti-dot')->toContain('data-news-for="messages"')->toContain('data-news="0"')->toContain('--pp-i: 0')
        ->and($buttons[1])->toContain('is-truck')->toContain('pp-ti-truck')->toContain('--pp-i: 1')
        ->and($buttons[2])->toContain('is-invoice')->toContain('pp-ti-line')
        ->and($card($quiet))->toContain('data-news-for="notices"')->toContain('data-news="0"');

    // a read お知らせ and a new 納品書: still no glow on the お知らせ card, the 納品書 button only counts
    $old = PartnerNotice::query()->create(['title' => '前のお知らせ', 'audience' => NoticeAudience::All->value, 'published_at' => now()->subDays(3)]);
    $this->actingAs($this->account, 'partner')->get(route('partner.notices.show', $old->id))->assertOk();
    auth()->shouldUse('web');
    portalDeliveryNote($this->alpha, '未')->update(['send_status' => '未送済']);
    $busy = $page();
    expect($card($busy))->toContain('data-news="0"')
        ->and($tiles($busy)[1])->toContain('data-news-for="delivery-notes"')->toContain('data-news="1"');

    // a new message: the メッセージ button is marked (its frame glows, live through data-news-for)
    $messaging = app(PartnerMessaging::class);
    $messaging->sendFromStaff($this->admin, $messaging->threadFor($this->alpha->id), 'ご確認ください。', null);
    expect($tiles($page())[0])->toContain('data-news="1"');

    // a 未読 お知らせ: the お知らせ card glows; never a hand, whatever is new
    PartnerNotice::query()->create(['title' => '新しいお知らせ', 'audience' => NoticeAudience::All->value, 'published_at' => now()->subDay()]);
    $html = $page();
    expect($card($html))->toContain('data-news="1"')
        ->and($html)->not->toContain('pp-home-hand')
        ->toContain('<li class="is-unread">')
        ->toMatch('/class="pp-icon-button is-bell"[^>]*data-news="1"/')
        ->toContain('<span class="pp-home-row-go" aria-hidden="true">');

    // the glow is tied to what is new; motion stops for people who ask for less, never restyles the page on use;
    // お知らせ first when stacked; no hand in the styles or the script
    $css = (string) file_get_contents(base_path('modules/PartnerPortal/Resources/assets/portal.css'));
    $script = (string) file_get_contents(base_path('modules/PartnerPortal/Resources/assets/portal.js'));
    expect($css)->toContain('.pp-home-card.is-notices[data-news="1"], .pp-home-tile[data-news-for="messages"][data-news="1"] { animation: pp-glow')
        ->not->toMatch('/\.pp-home-card\.is-notices \{[^}]*pp-glow/')
        ->toContain('prefers-reduced-motion: reduce')->not->toContain(':has(')->not->toContain('order: -1')
        ->not->toContain('pp-home-hand')
        ->and($script)->not->toContain('hand');
});

it('highlights the 未読 通知 with a 未読 tag (user 2026-12-15)', function () {
    portalDeliveryNote($this->alpha, '未')->update(['send_status' => '未送済']);
    portalDeliveryNote($this->alpha, '未')->update(['send_status' => '未送済']);
    $this->actingAs($this->account, 'partner');
    $first = PartnerNotification::query()->where('partner_account_id', $this->account->id)->orderBy('id')->firstOrFail();
    $this->get(route('partner.notifications.open', $first->id));

    $html = (string) $this->get('/partner/notifications')->assertOk()->getContent();
    expect(substr_count($html, 'class="pp-row is-unread"'))->toBe(1)
        ->and(substr_count($html, '<span class="pp-row-new">未読</span>'))->toBe(1);
});

it('marks where the unread part of a chat begins and what the other side has read, as in a messenger (user 2026-12-15)', function () {
    $admin = User::factory()->admin()->create();
    $messaging = app(PartnerMessaging::class);
    $thread = $messaging->threadFor($this->alpha->id);

    Carbon::setTestNow(now()->subHour());
    $question = $messaging->sendFromPartner($this->account, '納品日を教えてください。', null);
    Carbon::setTestNow(now()->addMinutes(5));
    $messaging->markReadByStaff($thread->fresh());
    Carbon::setTestNow(now()->addMinutes(5));
    $first = $messaging->sendFromStaff($admin, $thread->fresh(), '水曜日です。', null);
    Carbon::setTestNow(now()->addMinutes(1));
    $messaging->sendFromStaff($admin, $thread->fresh(), '午前中です。', null);
    Carbon::setTestNow();

    // the 取引先: 「ここから未読」 before the company's first unread message, both marked, 既読 under its own question
    expect(PartnerMessaging::firstUnreadId($thread->fresh(), forStaff: false))->toBe($first->id);
    $html = (string) $this->actingAs($this->account, 'partner')->get('/partner/messages')->assertOk()->getContent();
    expect($html)->toMatch('/ここから未読メッセージ（<b data-unread-count>2<\/b>件）.*?data-message-id="'.$first->id.'"/s')
        ->and(substr_count($html, 'class="pp-msg is-unread"'))->toBe(2)
        ->and($html)->toMatch('/data-message-id="'.$question->id.'".*?<span class="pp-msg-read" data-read\s*>既読<\/span>/s');
    // opened: read, so nothing is unread next time
    expect(PartnerMessaging::firstUnreadId($thread->fresh(), forStaff: false))->toBeNull()
        ->and((string) $this->get('/partner/messages')->getContent())->not->toContain('ここから未読');
    $this->getJson('/partner/messages/feed?after=0')->assertOk()->assertJsonPath('messages.0.read', true);
    auth()->shouldUse('web');

    // the company: the 取引先's new message is unread for it, its own answers 既読
    Carbon::setTestNow(now()->addMinutes(1));
    $thanks = $messaging->sendFromPartner($this->account, 'ありがとうございます。', null);
    Carbon::setTestNow();
    $component = Livewire::actingAs($admin, 'web')->test(PartnerPortalPage::class, ['thread' => $thread->id]);
    expect($component->get('unreadFrom'))->toBe($thanks->id);
    $staffHtml = $component->html();
    expect($staffHtml)->toContain('ここから未読メッセージ（1件）')
        ->and(substr_count($staffHtml, 'sfk-pp-msg is-unread'))->toBe(1)
        ->and(substr_count($staffHtml, '<span class="sfk-pp-msg-read">既読</span>'))->toBe(2);
});

it('lets the 取引先 write to its 自社担当者, who read and answer its chat — only theirs (user 2026-12-15)', function () {
    $yamada = User::factory()->create(['name' => '山田 一郎']);
    $sato = User::factory()->create(['name' => '佐藤 花子']);
    $other = User::factory()->create(['name' => '鈴木 次郎']);
    $this->alpha->staff()->sync([$yamada->id, $sato->id]);
    $this->beta->staff()->sync([$other->id]);
    portalAccount($this->beta);

    // the chat offers 担当者全員 and each 担当者
    $this->actingAs($this->account, 'partner')->get('/partner/messages')->assertOk()
        ->assertSee(['宛先', '担当者全員', '山田 一郎', '佐藤 花子'])->assertDontSee('鈴木 次郎');

    // to one 担当者: that person and the administrators are told, not the other 担当者
    $this->postJson('/partner/messages', ['body' => '見積をお願いします。', 'to' => $sato->id])
        ->assertOk()->assertJsonPath('messages.0.to', '佐藤 花子');
    $message = PartnerMessage::query()->sole();
    $thread = $message->thread;
    expect($message->to_user_id)->toBe($sato->id)
        ->and($sato->notifications()->count())->toBe(1)
        ->and($sato->notifications()->first()->data['kind'])->toBe(PartnerMessaging::STAFF_NOTIFICATION)
        ->and((string) $sato->notifications()->first()->data['title'])->toContain('佐藤 花子 宛')
        ->and($yamada->notifications()->count())->toBe(0)
        ->and($this->admin->notifications()->count())->toBe(1);

    // another 取引先's 担当者, or nobody's, cannot be written to
    $this->postJson('/partner/messages', ['body' => 'x', 'to' => $other->id])->assertUnprocessable()->assertJsonValidationErrors('to');

    // the 担当者 sees 取引先メッセージ with its 返信待ち, the chat (with the 宛先), and answers
    expect(PartnerMessaging::staffMayUseInbox($sato))->toBeTrue()
        ->and(PartnerMessaging::awaitingFor($sato))->toBe(1)
        ->and(PartnerMessaging::awaitingFor($other))->toBe(0)
        ->and(PartnerMessaging::staffMayUseInbox(User::factory()->create()))->toBeFalse()
        ->and(PartnerPortalPage::shouldRegisterNavigation())->toBeFalse();
    $this->actingAs($sato, 'web');
    $this->getJson('/core/message-sources')->assertExactJson(['partners' => 1]);
    Livewire::test(PartnerPortalPage::class, ['thread' => $thread->id])
        ->assertOk()
        ->assertSee(['見積をお願いします。', '→ 佐藤 花子 宛', '担当 佐藤 花子、山田 一郎'])
        // only the メッセージ tab
        ->assertSee("wire:click=\"setTab('messages')\"", false)
        ->assertDontSee(["setTab('accounts')", "setTab('notices')", "setTab('activity')", 'アクセス履歴'], false)
        ->set('tab', 'accounts')->call('setTab', 'accounts')->assertSet('tab', 'messages')
        ->set('reply', '本日お送りします。')
        ->call('sendReply')
        ->assertHasNoErrors();
    expect($thread->fresh()->awaitsReply())->toBeFalse();
    $this->actingAs($this->account, 'partner')->get('/partner/messages')->assertSee('本日お送りします。');

    // to all of them: every 担当者 is told
    $this->postJson('/partner/messages', ['body' => 'よろしくお願いします。'])->assertOk()->assertJsonPath('messages.0.to', null);
    expect($yamada->notifications()->count())->toBe(1);

    // a 担当者 of another 取引先 neither lists, opens nor answers this chat, nor reads its files
    $this->actingAs($other, 'web');
    Livewire::test(PartnerPortalPage::class, ['thread' => $thread->id])
        ->assertOk()
        ->assertSet('thread', null)
        ->assertDontSee('見積をお願いします。')
        ->assertDontSee('株式会社アルファ');
    expect(fn () => app(PartnerMessaging::class)->sendFromStaff($other, $thread, '割り込み', null))->toThrow(ValidationException::class);
    $this->actingAs($this->account, 'partner')
        ->post('/partner/messages', ['file' => UploadedFile::fake()->create('図面.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertOk();
    $file = PartnerMessage::query()->whereNotNull('attachment_path')->sole();
    $this->actingAs($other, 'web')->get('/partner-portal/files/'.$file->id)->assertNotFound();
    $this->actingAs($yamada, 'web')->get('/partner-portal/files/'.$file->id)->assertOk();
});

it('shows one 担当者 as the fixed 宛先, and none without 担当者 (user 2026-12-15)', function () {
    $this->actingAs($this->account, 'partner')->get('/partner/messages')->assertOk()->assertDontSee(['宛先', '担当者全員']);

    $yamada = User::factory()->create(['name' => '山田 一郎']);
    $this->alpha->staff()->sync([$yamada->id]);
    $this->get('/partner/messages')->assertOk()
        ->assertSee(['宛先', '山田 一郎', 'name="to" value="'.$yamada->id.'"'], false)
        ->assertDontSee('担当者全員');
});

it('tells the customer when a 納品書 is published, once', function () {
    $note = portalDeliveryNote($this->alpha, '未');
    expect(PartnerNotification::query()->count())->toBe(0);

    $note->update(['send_status' => '未送済']);
    $note->update(['send_status' => '済']);

    expect(PartnerNotification::query()->where('kind', PartnerNotificationKind::DeliveryNote->value)->count())->toBe(1);
});

it('answers the pulse only with its signature, without a session', function () {
    $url = PortalPulse::url($this->account);

    $this->get($url)->assertOk()->assertJsonStructure(['v']);
    $this->get(str_replace(PortalPulse::signature($this->alpha->id, $this->account->id), str_repeat('0', 40), $url))->assertNotFound();
});

it('searches the lists while typing, without Enter (user 2026-12-09)', function () {
    config(['partner-portal.orders_enabled' => true]); // 注文状況 hidden for now (PP-13)
    Order::query()->create(['customer_id' => $this->alpha->id, 'quantity' => '1000', 'product_name' => '長3クラフト']);
    Order::query()->create(['customer_id' => $this->alpha->id, 'quantity' => '500', 'product_name' => '角2白']);
    $this->actingAs($this->account, 'partner');

    // the form, and the parts the script swaps with those of the fetched page
    $this->get('/partner/orders')->assertOk()
        ->assertSee('data-live-search', false)
        ->assertSee('data-live-part="results"', false)
        ->assertSee('data-live-part="tabs"', false);
    $this->get('/partner/delivery-notes')->assertOk()
        ->assertSee('data-live-search', false)
        ->assertSee('data-live-part="results"', false)
        ->assertSee('data-live-part="clear"', false);

    // what the script fetches: the same page narrowed to the words
    $this->get('/partner/orders?filter=all&q='.urlencode('クラフト'))->assertOk()->assertSee('長3クラフト')->assertDontSee('角2白');

    $script = (string) file_get_contents(base_path('modules/PartnerPortal/Resources/assets/portal.js'));
    expect($script)->toContain("querySelectorAll('form[data-live-search]')")
        ->and($script)->toContain('event.isComposing')
        ->and($script)->toContain('replaceState');

    $account = portalAccount($this->supplier);
    $this->actingAs($account, 'partner')->get('/partner/purchases')->assertOk()
        ->assertSee('data-live-search', false)
        ->assertSee('data-live-part="results"', false);
});

it('shows a misspelled search for its corrected words, with the search as typed one click away (user 2026-12-16)', function () {
    $note = portalDeliveryNote($this->alpha, '済');
    $other = portalDeliveryNote($this->beta, '済'); // another 取引先's 長3封筒: never a value of the correction
    $this->actingAs($this->account, 'partner');

    $this->get('/partner/delivery-notes?q='.urlencode('長3封簡'))->assertOk()
        ->assertSee($note->number)
        ->assertSee('「長3封簡」に一致するものがなかったため、近い言葉<strong>「長3封筒」</strong>の結果を表示しています。', false)
        ->assertSee('「長3封簡」で検索し直す')
        ->assertSee('検索をクリア')
        ->assertSee('exact=1', false)
        ->assertDontSee($other->number);

    $this->get('/partner/delivery-notes?exact=1&q='.urlencode('長3封簡'))->assertOk()
        ->assertDontSee($note->number)
        ->assertSee('条件に合う納品書はありません')
        ->assertSee('条件をクリア');
});

it('says why a portal list is empty and what to do next (user 2026-12-16)', function () {
    $this->actingAs($this->account, 'partner');

    $this->get('/partner/delivery-notes')->assertOk()
        ->assertSee('納品書はまだありません')
        ->assertSee('PDFで保存・印刷できます')
        ->assertSee('メッセージで問い合わせる');
    $this->get('/partner/notices')->assertOk()->assertSee('お知らせはまだありません')->assertSee('ホームへ戻る');
    $this->get('/partner/messages')->assertOk()->assertSee('メッセージはまだありません')->assertSee('href="#pp-chat-body"', false);
});
