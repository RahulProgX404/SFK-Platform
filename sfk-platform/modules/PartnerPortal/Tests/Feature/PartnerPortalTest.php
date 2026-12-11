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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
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

it('locks an account after 3 wrong passwords in a row until an administrator unlocks it', function () {
    $wrong = fn () => $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'wrong-pass1']);

    $wrong()->assertSessionHasErrors(['email' => PortalAuthController::FAILED]);
    $wrong()->assertSessionHasErrors(['email' => PortalAuthController::FAILED.LoginLock::LAST_TRY]);
    $wrong()->assertSessionHasErrors(['email' => LoginLock::LOCKED]);

    expect($this->account->fresh()->locked_at)->not->toBeNull()
        ->and($this->account->fresh()->statusLabel())->toBe('ロック中')
        ->and($this->admin->notifications->filter(fn ($notification): bool => ($notification->data['kind'] ?? null) === LoginLock::NOTIFICATION)->count())->toBe(1);

    // not even the right password signs in
    $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123'])->assertSessionHasErrors(['email' => LoginLock::LOCKED]);
    $this->assertGuest('partner');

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

it('opens お知らせ after the sign-in while one is 未読, and counts them on the tab (user 2026-12-10)', function () {
    $login = fn () => $this->post('/partner/login', ['email' => $this->account->email, 'password' => 'secret-123']);

    // no notice: the home page, no count on the tab
    $login()->assertRedirect('/partner');
    expect($this->get('/partner')->getContent())->toMatch('/class="pp-count" data-badge="notices"\s+hidden\s*>/');
    $this->getJson('/partner/badges')->assertJson(['notices' => 0]);
    $this->post('/partner/logout');

    $everyone = PortalNotice::query()->create(['title' => '全員へのお知らせ', 'audience' => PortalNoticeAudience::Everyone, 'published_at' => now()->subMinute()]);
    $own = PartnerNotice::query()->create(['title' => '出荷のお知らせ', 'audience' => NoticeAudience::Customers]);
    // not for this customer: the company only, suppliers only
    PortalNotice::query()->create(['title' => '社内', 'audience' => PortalNoticeAudience::Company]);
    PartnerNotice::query()->create(['title' => '仕入先のみ', 'audience' => NoticeAudience::Suppliers]);

    $login()->assertRedirect('/partner/notices');
    $page = $this->get('/partner/notices')->assertOk()->assertSee('未読')->assertSee('すべて既読にする');
    expect($page->getContent())->toMatch('/class="pp-count" data-badge="notices"\s*>2</');
    $this->getJson('/partner/badges')->assertJson(['notices' => 2]);

    // opening one reads it; the count follows
    expect($this->get('/partner/notices/'.$own->id)->assertOk()->getContent())->toMatch('/class="pp-count" data-badge="notices"\s*>1</');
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

it('counts the company\'s unread messages on the メッセージ tab (user 2026-12-10)', function () {
    $thread = app(PartnerMessaging::class)->sendFromPartner($this->account, '見積をお願いします', null)->thread;
    foreach (['承知しました', '本日中にお送りします', '送付しました'] as $text) {
        $this->travel(1)->seconds();
        app(PartnerMessaging::class)->sendFromStaff($this->admin, $thread->fresh(), $text, null);
    }

    $this->actingAs($this->account, 'partner')->getJson('/partner/badges')->assertJson(['messages' => 3]);
    expect($this->get('/partner')->getContent())->toMatch('/class="pp-count" data-badge="messages"\s*>3</');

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
