<?php

/*
 * アカウントの切り替え (login.md, 2026-12-03; AccountSwitchController): from the dashboards' user menu, another account
 * proved with its own password — a new sign-in on a new session, never an impersonation; a wrong password changes
 * nothing.
 */

use App\Models\User;
use Modules\Core\Application\Auth\DeviceAccounts;
use Modules\Core\Application\Auth\LoginHint;
use Modules\Core\Application\Auth\LoginLock;
use Modules\Core\Domain\People\EmploymentStatus;
use Modules\Core\Filament\Support\ThemeAssets;
use Modules\Core\Http\AccountAssets;
use Modules\Core\Http\Controllers\LoginController;

beforeEach(function () {
    $this->first = grantDashboards(User::factory()->admin()->create(['email' => 'first@s-f-k.co.jp', 'password' => 'First-1234']), 'erp');
    $this->second = grantDashboards(User::factory()->create(['email' => 'second@s-f-k.co.jp', 'password' => 'Second-1234']), 'erp');
});

it('offers アカウントの切り替え in the user menu and on the portal', function () {
    $this->actingAs($this->first);

    $this->get('/erp')->assertOk()
        ->assertSee('アカウントの切り替え')
        ->assertSee(route('core.account.switch'), false)
        ->assertSee('data-sfk-account-switch', false);
    $this->get('/portal')->assertOk()->assertSee(route('core.account.switch'), false);
});

it('shows the selector for the signed-in user, without the current account', function () {
    $this->actingAs($this->first)
        ->get('/account/switch')
        ->assertOk()
        ->assertSee('アカウントの切り替え')
        ->assertSee('data-current="first"', false)
        ->assertSee('切り替える');

    // inside the dialog: no header, キャンセル, the form says so
    $this->get('/account/switch?embed=1')->assertOk()
        ->assertSee('is-bare', false)
        ->assertSee('キャンセル')
        ->assertSee('name="embed" value="1"', false)
        ->assertDontSee('kt-header"', false);
});

it('needs a signed-in user', function () {
    $this->get('/account/switch')->assertRedirect('/login');
    $this->post('/account/switch', ['login' => 'second', 'password' => 'Second-1234'])->assertRedirect('/login');

    $this->assertGuest();
});

it('switches to another account with its password, on a new session', function () {
    $this->actingAs($this->first);
    $this->get('/account/switch');
    session()->put('from-first', 'kept?');
    $before = session()->getId();
    $token = session()->token();

    $this->post('/account/switch', ['login' => 'second', 'password' => 'Second-1234'])
        ->assertRedirect('/portal')
        ->assertCookie(LoginHint::COOKIE, 'second', encrypted: false);

    $this->assertAuthenticatedAs($this->second);
    expect(session()->getId())->not->toBe($before)
        ->and(session()->token())->not->toBe($token)
        ->and(session()->has('from-first'))->toBeFalse()
        ->and($this->second->fresh()->last_login_at)->not->toBeNull();

    // the second account's rights, not the first's (an employee does not reach 共通管理)
    $this->get('/settings')->assertForbidden();
});

it('moves the whole window from inside the dialog', function () {
    $this->actingAs($this->first)
        ->post('/account/switch', ['login' => 'second', 'password' => 'Second-1234', 'embed' => '1'])
        ->assertOk()
        ->assertSee('location.replace', false)
        ->assertSee(str_replace('/', '\/', route('core.portal')), false);

    $this->assertAuthenticatedAs($this->second);
});

it('keeps the user signed in as before after a wrong password', function () {
    $this->actingAs($this->first);
    $this->get('/account/switch?embed=1');

    $this->post('/account/switch', ['login' => 'second', 'password' => 'wrong', 'embed' => '1'])
        ->assertRedirect(route('core.account.switch', ['embed' => 1]))
        ->assertSessionHasErrors(['login' => LoginController::EMPLOYEE_FAILED])
        ->assertCookieMissing(LoginHint::COOKIE);

    $this->assertAuthenticatedAs($this->first);
    $this->get('/settings')->assertOk();
});

it('never switches without the target account\'s own password', function () {
    $this->actingAs($this->first);

    // the signed-in account's password, a user id, an e-mail address: none of them prove the other account
    $this->post('/account/switch', ['login' => 'second', 'password' => 'First-1234'])->assertSessionHasErrors('login');
    $this->post('/account/switch', ['login' => (string) $this->second->id, 'password' => 'Second-1234'])->assertSessionHasErrors('login');
    $this->post('/account/switch', ['login' => $this->second->email, 'password' => 'Second-1234'])->assertSessionHasErrors('login');
    $this->post('/account/switch', ['user_id' => $this->second->id])->assertSessionHasErrors('login');

    $this->assertAuthenticatedAs($this->first);
});

it('does not switch to スーパー管理者 or to people who left', function () {
    User::factory()->superAdmin()->create(['email' => 'root@sfk.co.jp', 'password' => 'Root-1234']);
    User::factory()->create(['email' => 'left@s-f-k.co.jp', 'password' => 'Left-1234', 'employment_status' => EmploymentStatus::Retired]);
    $this->actingAs($this->first);

    $this->post('/account/switch', ['login' => 'root', 'password' => 'Root-1234'])
        ->assertSessionHasErrors(['login' => LoginController::EMPLOYEE_FAILED]);
    $this->post('/account/switch', ['login' => 'left', 'password' => 'Left-1234'])
        ->assertSessionHasErrors(['login' => 'このアカウントではログインできません。']);

    $this->assertAuthenticatedAs($this->first);
});

it('slows down guessing another account\'s password', function () {
    $this->actingAs($this->first);

    foreach (range(1, 5) as $attempt) {
        $this->post('/account/switch', ['login' => 'second', 'password' => 'wrong']);
    }

    $this->post('/account/switch', ['login' => 'second', 'password' => 'Second-1234'])->assertSessionHasErrors('login');
    $this->assertAuthenticatedAs($this->first);
});

it('signs the first account out of this device only', function () {
    $this->actingAs($this->first);
    $token = $this->first->fresh()->getRememberToken();

    $this->post('/account/switch', ['login' => 'second', 'password' => 'Second-1234'])->assertRedirect('/portal');

    // its remember-me token is not changed: its other devices stay signed in
    expect($this->first->fresh()->getRememberToken())->toBe($token);
});

it('puts the switch dialog and the history count into every dashboard\'s theme script', function () {
    $js = ThemeAssets::bundle()['js'];

    expect($js)->toContain('window.sfkAccountSwitch')
        ->toContain('window.sfkAccountHistory')
        ->toContain("url.searchParams.set('embed', '1')");
});

/*
 * One-tap switching (user, 2026-12-03): accounts signed in with ログインしたままにする on this device switch back without
 * their password (DeviceAccounts), proved by their own remember token, never by an id the page sends.
 */

/** Signs in 'first' with ログインしたままにする, switches to 'second' the same way; the device cookie they leave. */
function keepBothOnThisDevice(): string
{
    $login = test()->post('/login', ['login' => 'first', 'password' => 'First-1234', 'remember' => '1'])->assertRedirect('/portal');
    $switch = test()->withCookie(DeviceAccounts::COOKIE, $login->getCookie(DeviceAccounts::COOKIE)->getValue())
        ->post('/account/switch', ['login' => 'second', 'password' => 'Second-1234', 'remember' => '1'])
        ->assertRedirect('/portal');

    test()->assertAuthenticatedAs(test()->second);

    return $switch->getCookie(DeviceAccounts::COOKIE)->getValue();
}

it('switches back with one tap to an account kept signed in on this device', function () {
    $cookie = keepBothOnThisDevice();

    // the selector marks it: the signed-in account is left out
    $this->withCookie(DeviceAccounts::COOKIE, $cookie)->get('/account/switch')->assertOk()
        ->assertSee('data-kept="first"', false);
    // the selector's script (the account pages' cached script, AccountAssets) labels it
    expect(AccountAssets::bundle()['js'])->toContain('ログイン中');

    $before = session()->getId();
    $this->withCookie(DeviceAccounts::COOKIE, $cookie)
        ->post('/account/switch', ['login' => 'first'])
        ->assertRedirect('/portal')
        ->assertCookie(DeviceAccounts::COOKIE);

    $this->assertAuthenticatedAs($this->first);
    expect(session()->getId())->not->toBe($before);
});

it('keeps the cookie to the device: encrypted, HTTP only, no password', function () {
    $response = $this->post('/login', ['login' => 'first', 'password' => 'First-1234', 'remember' => '1']);
    $raw = $response->getCookie(DeviceAccounts::COOKIE, decrypt: false);

    expect($raw->isHttpOnly())->toBeTrue()
        ->and($raw->getValue())->not->toContain('first')
        ->and($response->getCookie(DeviceAccounts::COOKIE)->getValue())->not->toContain('First-1234')
        ->not->toContain((string) $this->first->fresh()->password);
});

it('asks for the password of an account not kept signed in', function () {
    $login = $this->post('/login', ['login' => 'first', 'password' => 'First-1234'])->assertRedirect('/portal');
    $cookie = $login->getCookie(DeviceAccounts::COOKIE)?->getValue() ?? '';
    $this->withCookie(DeviceAccounts::COOKIE, $cookie)
        ->post('/account/switch', ['login' => 'second', 'password' => 'Second-1234', 'remember' => '1'])->assertRedirect('/portal');

    $this->post('/account/switch', ['login' => 'first'])
        ->assertSessionHasErrors(['login' => 'パスワードを入力してください。']);
    $this->assertAuthenticatedAs($this->second);
});

it('ends one-tap switching with a password change, leaving or a forged cookie', function () {
    $cookie = keepBothOnThisDevice();
    $this->first->forceFill(['password' => 'Changed-1234'])->save();
    $this->withCookie(DeviceAccounts::COOKIE, $cookie)->post('/account/switch', ['login' => 'first'])->assertSessionHasErrors('login');
    $this->assertAuthenticatedAs($this->second);

    $this->first->forceFill(['password' => 'First-1234'])->save();
    $cookie = keepBothOnThisDevice();
    $this->first->forceFill(['employment_status' => EmploymentStatus::Retired])->save();
    $this->withCookie(DeviceAccounts::COOKIE, $cookie)->post('/account/switch', ['login' => 'first'])->assertSessionHasErrors('login');
    $this->assertAuthenticatedAs($this->second);

    // an id with a made-up token proves nothing
    $forged = json_encode([['id' => $this->first->id, 'token' => 'made-up', 'digest' => 'made-up']]);
    $this->first->forceFill(['employment_status' => EmploymentStatus::Active])->save();
    $this->withCookie(DeviceAccounts::COOKIE, (string) $forged)->post('/account/switch', ['login' => 'first'])->assertSessionHasErrors('login');
    $this->assertAuthenticatedAs($this->second);
});

it('ends one-tap switching for every account at ログアウト', function () {
    $cookie = keepBothOnThisDevice();

    $this->withCookie(DeviceAccounts::COOKIE, $cookie)->post('/logout')
        ->assertRedirect('/login')
        ->assertCookieExpired(DeviceAccounts::COOKIE);
    $this->assertGuest();
});

it('refuses to switch to a locked account, even one kept on this device', function () {
    $this->second->forceFill(['locked_at' => now()])->saveQuietly();
    $this->actingAs($this->first);

    $this->post('/account/switch', ['login' => 'second', 'password' => 'Second-1234'])
        ->assertSessionHasErrors(['login' => LoginLock::LOCKED]);

    $this->assertAuthenticatedAs($this->first);
});
