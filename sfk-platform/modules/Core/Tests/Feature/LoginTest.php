<?php

/*
 * The single login page of the whole system (/login), login.md (2026-12-03): 従業員ログイン — select your account
 * (ログインID = the e-mail address's local part) and enter its password — and スーパー管理者, the only e-mail login,
 * accepted for スーパー管理者 accounts only (checked on the server). Dashboards have no login page of their own.
 */

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Core\Application\Auth\LoginHint;
use Modules\Core\Application\Auth\LoginLock;
use Modules\Core\Domain\People\EmploymentStatus;
use Modules\Core\Http\Controllers\LoginController;

function employeeLogin(User $user, string $password): array
{
    return ['login' => strstr($user->email, '@', true), 'password' => $password];
}

it('shows the SFK システム login page with both forms', function () {
    $html = $this->get('/login')
        ->assertOk()
        ->assertSee('SFK システム')
        ->assertSee('従業員ログイン')
        ->assertSee('スーパー管理者')
        ->assertSee('ログインID')
        ->assertSee('パスワード')
        ->assertSee('この端末に記憶する')
        ->assertSee('アカウントを選択')
        ->assertSee('メールアドレス')
        ->assertSee('action="'.route('login.store').'"', false)
        ->assertSee('action="'.route('login.admin').'"', false)
        ->getContent();

    // forms the browser's password manager recognises: a user name field and the current password in each
    expect($html)
        ->toMatch('/<input[^>]*name="login"[^>]*autocomplete="username"/')
        ->toMatch('/<input[^>]*name="email"[^>]*autocomplete="username"/')
        ->and(substr_count($html, 'autocomplete="current-password"'))->toBe(2)
        // the remember choice stays in the browser: no field of that name is sent
        ->and($html)->not->toMatch('/name="remember_account"/')
        // the employee list is fetched when the page opens, never put into it
        ->and($html)->toContain('data-endpoint="'.route('login.accounts').'"');
});

it('opens the スーパー管理者 tab from ?admin=1', function () {
    expect($this->get('/login?admin=1')->assertOk()->getContent())
        ->toMatch('/id="kt-panel-employee"[^>]*\shidden/')
        ->not->toMatch('/id="kt-panel-admin"[^>]*\shidden/');

    expect($this->get('/login')->getContent())
        ->toMatch('/id="kt-panel-admin"[^>]*\shidden/')
        ->not->toMatch('/id="kt-panel-employee"[^>]*\shidden/');
});

it('signs an employee in with the selected account and opens the dashboard selection', function () {
    $user = grantDashboards(User::factory()->create(['email' => 'tomy@s-f-k.co.jp', 'password' => 'Login-1234']), 'erp');

    $this->post('/login', ['login' => 'tomy', 'password' => 'Login-1234'])
        ->assertRedirect('/portal')
        ->assertCookie(LoginHint::COOKIE, 'tomy', encrypted: false);

    $this->assertAuthenticatedAs($user);
});

it('takes the ログインID in any case and width', function () {
    $user = User::factory()->create(['email' => 'Tomy@s-f-k.co.jp', 'password' => 'Login-1234']);

    $this->post('/login', ['login' => ' ＴＯＭＹ ', 'password' => 'Login-1234'])->assertRedirect('/portal');

    $this->assertAuthenticatedAs($user);
});

it('lets administrators sign in through the employee login', function () {
    $admin = User::factory()->admin()->create(['password' => 'Admin-1234']);

    $this->post('/login', employeeLogin($admin, 'Admin-1234'))->assertRedirect('/portal');

    $this->assertAuthenticatedAs($admin);
});

it('returns to the page first asked for', function () {
    $user = grantDashboards(User::factory()->create(['password' => 'Login-1234']), 'erp');

    $this->get('/erp')->assertRedirect('/login');
    $this->post('/login', employeeLogin($user, 'Login-1234'))->assertRedirect('/erp');
});

it('lets an employee sign in right after an admin logged out of 共通管理', function () {
    $admin = User::factory()->admin()->create(['password' => 'Admin-1234']);
    $employee = grantDashboards(User::factory()->create(['password' => 'Staff-1234']), 'erp');

    $this->post('/login', employeeLogin($admin, 'Admin-1234'));
    $this->get('/settings')->assertOk();
    $this->post('/settings/logout')->assertRedirect('/login');
    $this->assertGuest();

    $this->post('/login', employeeLogin($employee, 'Staff-1234'))->assertRedirect('/portal');
    $this->assertAuthenticatedAs($employee);
    $this->get('/erp')->assertOk();
});

it('logs out from the account pages too', function () {
    $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/login');

    $this->assertGuest();
});

it('answers a wrong password and an unknown account alike, keeps the selected account and sets no hint', function () {
    $user = User::factory()->create(['password' => 'Login-1234']);

    $this->from('/login')->post('/login', employeeLogin($user, 'wrong'))
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['login' => LoginController::EMPLOYEE_FAILED])
        ->assertSessionHasInput('login', strstr($user->email, '@', true))
        ->assertCookieMissing(LoginHint::COOKIE);

    $this->from('/login')->post('/login', ['login' => 'nobody-here', 'password' => 'Login-1234'])
        ->assertSessionHasErrors(['login' => LoginController::EMPLOYEE_FAILED])
        ->assertCookieMissing(LoginHint::COOKIE);

    $this->assertGuest();
});

it('never creates an account for an unknown ログインID', function () {
    $before = User::query()->count();

    $this->post('/login', ['login' => 'new-person', 'password' => 'Login-1234'])->assertSessionHasErrors('login');

    expect(User::query()->count())->toBe($before);
    $this->assertGuest();
});

it('does not let people who left the company sign in', function () {
    $user = User::factory()->create(['password' => 'Login-1234', 'employment_status' => EmploymentStatus::Retired]);

    $this->from('/login')
        ->post('/login', employeeLogin($user, 'Login-1234'))
        ->assertSessionHasErrors(['login' => 'このアカウントではログインできません。']);

    $this->assertGuest();
});

it('lets 休職中 employees sign in', function () {
    $user = User::factory()->create(['password' => 'Login-1234', 'employment_status' => EmploymentStatus::OnLeave]);

    $this->post('/login', employeeLogin($user, 'Login-1234'))->assertRedirect('/portal');

    $this->assertAuthenticatedAs($user);
});

it('refuses an e-mail address on the employee login', function () {
    $user = User::factory()->create(['password' => 'Login-1234']);

    // the former form's field, and an address typed as ログインID
    $this->post('/login', ['email' => $user->email, 'password' => 'Login-1234'])->assertSessionHasErrors(['login' => 'アカウントを選択してください。']);
    $this->post('/login', ['login' => $user->email, 'password' => 'Login-1234'])->assertSessionHasErrors('login');

    $this->assertGuest();
});

it('keeps スーパー管理者 off the employee login', function () {
    $superAdmin = User::factory()->superAdmin()->create(['email' => 'root@sfk.co.jp', 'password' => 'Root-1234']);

    $this->post('/login', ['login' => 'root', 'password' => 'Root-1234'])
        ->assertSessionHasErrors(['login' => LoginController::EMPLOYEE_FAILED]);

    $this->assertGuest();
    expect($superAdmin->fresh()->last_login_at)->toBeNull();
});

it('signs スーパー管理者 in with their e-mail address', function () {
    $superAdmin = User::factory()->superAdmin()->create(['password' => 'Root-1234']);

    $this->post('/login/admin', ['email' => $superAdmin->email, 'password' => 'Root-1234'])
        ->assertRedirect('/portal')
        ->assertCookieMissing(LoginHint::COOKIE);

    $this->assertAuthenticatedAs($superAdmin);
});

it('refuses the e-mail login to employees and administrators with the same message as a wrong password', function (string $type) {
    $user = User::factory()->state($type === 'admin' ? ['user_type' => 'admin'] : [])->create(['password' => 'Login-1234']);

    $this->from('/login?admin=1')
        ->post('/login/admin', ['email' => $user->email, 'password' => 'Login-1234'])
        ->assertRedirect('/login?admin=1')
        ->assertSessionHasErrors(['email' => LoginController::ADMIN_FAILED]);

    // whatever the request adds
    $this->post('/login/admin', ['email' => $user->email, 'password' => 'Login-1234', 'user_type' => 'super_admin', 'form' => 'admin'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    expect($user->fresh()->last_login_at)->toBeNull();
})->with(['employee', 'admin']);

it('rejects a wrong スーパー管理者 password', function () {
    $superAdmin = User::factory()->superAdmin()->create(['password' => 'Root-1234']);

    $this->post('/login/admin', ['email' => $superAdmin->email, 'password' => 'wrong'])
        ->assertSessionHasErrors(['email' => LoginController::ADMIN_FAILED]);

    $this->assertGuest();
});

it('slows down repeated failures', function () {
    $user = User::factory()->create(['password' => 'Login-1234']);

    foreach (range(1, 5) as $attempt) {
        $this->post('/login', employeeLogin($user, 'wrong'));
    }

    $this->from('/login')
        ->post('/login', employeeLogin($user, 'Login-1234'))
        ->assertSessionHasErrors('login');

    $this->assertGuest();
});

it('slows down repeated スーパー管理者 failures', function () {
    $superAdmin = User::factory()->superAdmin()->create(['password' => 'Root-1234']);

    foreach (range(1, 5) as $attempt) {
        $this->post('/login/admin', ['email' => $superAdmin->email, 'password' => 'wrong']);
    }

    $this->post('/login/admin', ['email' => $superAdmin->email, 'password' => 'Root-1234'])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('renews the session id when signing in', function () {
    $user = User::factory()->create(['password' => 'Login-1234']);
    $this->get('/login');
    $before = session()->getId();

    $this->post('/login', employeeLogin($user, 'Login-1234'));

    expect(session()->getId())->not->toBe($before);
});

it('keeps an employee signed in with ログインしたままにする', function () {
    $user = User::factory()->create(['password' => 'Login-1234']);

    $response = $this->post('/login', [...employeeLogin($user, 'Login-1234'), 'remember' => '1']);

    expect(collect($response->headers->getCookies())->contains(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_')))->toBeTrue();
});

it('sends signed-in users from /login to the dashboard selection', function () {
    $this->actingAs(User::factory()->create())->get('/login')->assertRedirect('/portal');
});

it('locks an account after 3 wrong passwords in a row and tells the administrators (LoginLock, user 2026-12-09)', function () {
    $user = User::factory()->create(['password' => 'Login-1234']);
    $admin = User::factory()->admin()->create();

    $this->post('/login', employeeLogin($user, 'wrong'))->assertSessionHasErrors(['login' => LoginController::EMPLOYEE_FAILED]);
    $this->post('/login', employeeLogin($user, 'wrong'))->assertSessionHasErrors(['login' => LoginController::EMPLOYEE_FAILED.LoginLock::LAST_TRY]);
    $this->post('/login', employeeLogin($user, 'wrong'))->assertSessionHasErrors(['login' => LoginLock::LOCKED]);

    // not even the right password, until an administrator unlocks it
    $this->post('/login', employeeLogin($user, 'Login-1234'))->assertSessionHasErrors(['login' => LoginLock::LOCKED]);
    $this->assertGuest();
    expect($user->fresh()->locked_at)->not->toBeNull()
        ->and($admin->notifications->filter(fn ($notification): bool => ($notification->data['kind'] ?? null) === LoginLock::NOTIFICATION)->count())->toBe(1);

    LoginLock::unlock($user->fresh());
    RateLimiter::clear('login|'.strstr($user->email, '@', true).'|127.0.0.1');
    $this->post('/login', employeeLogin($user, 'Login-1234'))->assertRedirect('/portal');
    $this->assertAuthenticatedAs($user);
});

it('lifts the lock of an employee by itself after 15 minutes, so nobody can lock everyone out for good (security review 2026-12-17, S-09)', function () {
    $user = User::factory()->create(['password' => 'Login-1234']);
    $throttle = 'login|'.strstr($user->email, '@', true).'|127.0.0.1';
    $this->travelTo(now()->setTime(10, 0));
    foreach (range(1, LoginLock::MAX_FAILURES) as $attempt) {
        $this->post('/login', employeeLogin($user, 'wrong'));
    }
    expect(LoginLock::isLocked($user->fresh()))->toBeTrue()
        ->and(LoginLock::lockedUntil($user->fresh())?->format('H:i'))->toBe('10:15');

    // still locked just before the end, also with the right password
    $this->travelTo(now()->setTime(10, 14, 59));
    RateLimiter::clear($throttle);
    $this->post('/login', employeeLogin($user, 'Login-1234'))->assertSessionHasErrors(['login' => LoginLock::LOCKED]);
    $this->assertGuest();

    // after it: a wrong password counts from the first again (no new lock at once)…
    $this->travelTo(now()->setTime(10, 15));
    RateLimiter::clear($throttle);
    expect(LoginLock::isLocked($user->fresh()))->toBeFalse();
    $this->post('/login', employeeLogin($user, 'wrong'))->assertSessionHasErrors(['login' => LoginController::EMPLOYEE_FAILED]);
    expect($user->fresh()->failed_login_attempts)->toBe(1)->and($user->fresh()->locked_at)->toBeNull();

    // …and the right one signs in
    $this->post('/login', employeeLogin($user, 'Login-1234'))->assertRedirect('/portal');
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->failed_login_attempts)->toBe(0);
});

it('clears a lock that ran out at the next sign-in, and tells the administrators it lifts itself', function () {
    $user = User::factory()->create(['password' => 'Login-1234']);
    $admin = User::factory()->admin()->create();
    foreach (range(1, LoginLock::MAX_FAILURES) as $attempt) {
        $this->post('/login', employeeLogin($user, 'wrong'));
    }
    $notice = $admin->notifications->first(fn ($notification): bool => ($notification->data['kind'] ?? null) === LoginLock::NOTIFICATION);
    expect((string) ($notice->data['body'] ?? ''))->toContain('15分後に自動で解除されます');

    $this->travel(LoginLock::USER_LOCK_MINUTES)->minutes();
    RateLimiter::clear('login|'.strstr($user->email, '@', true).'|127.0.0.1');
    $this->post('/login', employeeLogin($user, 'Login-1234'))->assertRedirect('/portal');
    expect($user->fresh()->locked_at)->toBeNull()->and($user->fresh()->failed_login_attempts)->toBe(0);
});

it('starts the count of wrong passwords again after a sign-in', function () {
    $user = User::factory()->create(['password' => 'Login-1234']);

    $this->post('/login', employeeLogin($user, 'wrong'));
    $this->post('/login', employeeLogin($user, 'wrong'));
    $this->post('/login', employeeLogin($user, 'Login-1234'))->assertRedirect('/portal');

    expect($user->fresh()->failed_login_attempts)->toBe(0)
        ->and($user->fresh()->locked_at)->toBeNull();
});

it('never locks スーパー管理者, who unlock everyone else', function () {
    $superAdmin = User::factory()->superAdmin()->create(['password' => 'Root-1234']);

    foreach (range(1, 3) as $attempt) {
        $this->post('/login/admin', ['email' => $superAdmin->email, 'password' => 'wrong']);
    }

    expect($superAdmin->fresh()->locked_at)->toBeNull();
});
