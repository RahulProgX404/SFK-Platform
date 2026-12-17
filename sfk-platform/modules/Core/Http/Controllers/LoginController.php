<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use LogicException;
use Modules\Core\Access\UserType;
use Modules\Core\Application\Audit\SecurityLog;
use Modules\Core\Application\Auth\DeviceAccounts;
use Modules\Core\Application\Auth\LoginDirectory;
use Modules\Core\Application\Auth\LoginHint;
use Modules\Core\Application\Auth\LoginLock;
use Modules\Core\Domain\Auth\LoginId;

/**
 * The single login page of the whole system (/login). Dashboards have no login page of their own: after signing in,
 * users go to the dashboard selection portal (or the page they first asked for).
 *
 * Two forms (login.md, 2026-12-03):
 * - 従業員ログイン (管理者 and 従業員): select your account (LoginDirectory: 氏名 / ふりがな / 社員番号 / ログインID) →
 *   password. The form sends the account's ログインID — never an e-mail address — and the password.
 * - スーパー管理者: e-mail address and password, accepted only for an account whose ユーザー種別 is スーパー管理者 (checked
 *   here on the server for every request, whatever the page sent).
 *
 * Both answer the same message for an unknown account and a wrong password, count failures per account and address
 * (5, then a wait) on top of the route's limit, and renew the session on success. 3 wrong passwords in a row lock a
 * 管理者 / 従業員 account for 15 minutes, or until an administrator unlocks it (LoginLock, user 2026-12-09 / 12-17). Only accounts an administrator
 * created in ユーザー管理 exist: nothing here creates one.
 */
final class LoginController
{
    private const MAX_ATTEMPTS = 5;

    /**
     * Wrong スーパー管理者 passwords per address from all IPs together, within ACCOUNT_DECAY seconds (security review
     * 2026-12-17, S-06): スーパー管理者 are never locked (they unlock everyone else), so guessing spread over many
     * addresses is slowed down here instead — a wait, never a lock.
     */
    public const MAX_ACCOUNT_ATTEMPTS = 20;

    private const ACCOUNT_DECAY = 15 * 60;

    public const EMPLOYEE_FAILED = 'ログインIDまたはパスワードが正しくありません。Caps Lock や全角・半角を確認して、入力し直してください。';

    public const ADMIN_FAILED = 'メールアドレスまたはパスワードが正しくありません。Caps Lock や全角・半角を確認して、入力し直してください。';

    public const NOT_ALLOWED = 'このアカウントではログインできません。';

    public function create(Request $request): View|RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect()->route('core.portal');
        }

        return view('core::login', [
            'adminMode' => $request->boolean('admin') || session()->getOldInput('form') === 'admin',
        ]);
    }

    /** 従業員ログイン: the selected account's ログインID and its password. */
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'login' => ['required', 'string', 'max:'.LoginId::MAX_LENGTH],
            'password' => ['required', 'string'],
        ], [
            'login.required' => 'アカウントを選択してください。',
        ]);

        $loginId = LoginId::normalize((string) $credentials['login']);
        $throttleKey = 'login|'.$loginId.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            return $this->failed('login', self::tooMany(RateLimiter::availableIn($throttleKey)));
        }

        // an e-mail address is never a ログインID: the employee login cannot be used as the スーパー管理者's
        $user = LoginId::isValid($loginId) ? LoginDirectory::resolve($loginId) : null;

        // ログインのロック (3 wrong passwords in a row): not even the right password signs in for 15 minutes (or until unlocked)
        if ($user !== null && LoginLock::isLocked($user)) {
            RateLimiter::hit($throttleKey);

            return $this->failed('login', LoginLock::LOCKED);
        }

        if (! LoginDirectory::checkPassword($user, (string) $credentials['password']) || $user === null) {
            RateLimiter::hit($throttleKey);
            if ($user === null) {
                SecurityLog::record(SecurityLog::LOGIN_FAILED, ['account' => 'users', 'account_id' => null, 'reason' => 'unknown_login_id']);

                return $this->failed('login', self::EMPLOYEE_FAILED);
            }
            if (LoginLock::recordFailure($user)) {
                LoginLock::tellAboutUser($user);

                return $this->failed('login', LoginLock::LOCKED);
            }

            return $this->failed('login', LoginLock::failedMessage(self::EMPLOYEE_FAILED, $user));
        }

        if (! $user->employment_status->canSignIn()) {
            return $this->failed('login', self::NOT_ALLOWED);
        }

        RateLimiter::clear($throttleKey);
        LoginLock::recordSuccess($user);
        $this->signIn($request, $user, (string) $credentials['password']);

        return redirect()->intended(route('core.portal'))
            ->withCookie(LoginHint::cookie($loginId))
            // ログインしたままにする: also kept for アカウントの切り替え on this device (without it: no longer kept)
            ->withCookie($request->boolean('remember') ? DeviceAccounts::keep($request, $user) : DeviceAccounts::forget($request, $user->id));
    }

    /** スーパー管理者: e-mail address and password, only for スーパー管理者 accounts. */
    public function storeAdmin(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = 'login-admin|'.Str::lower((string) $credentials['email']).'|'.$request->ip();
        $accountKey = 'login-admin-account|'.hash('sha256', Str::lower((string) $credentials['email']));

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            return $this->failed('email', self::tooMany(RateLimiter::availableIn($throttleKey)), admin: true);
        }
        if (RateLimiter::tooManyAttempts($accountKey, self::MAX_ACCOUNT_ATTEMPTS)) {
            return $this->failed('email', self::tooMany(RateLimiter::availableIn($accountKey)), admin: true);
        }

        // the ユーザー種別 is part of the account looked up: any other account is "not found", as a wrong password
        $attempt = [
            'email' => (string) $credentials['email'],
            'password' => (string) $credentials['password'],
            fn ($query) => $query->where('user_type', UserType::SuperAdmin->value),
        ];

        if (! Auth::guard('web')->attempt($attempt, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey);
            RateLimiter::hit($accountKey, self::ACCOUNT_DECAY);

            return $this->failed('email', self::ADMIN_FAILED, admin: true);
        }

        $user = Auth::guard('web')->user();
        if (! $user instanceof User || ! $user->isSuperAdmin()) {
            $this->signOut($request);

            return $this->failed('email', self::ADMIN_FAILED, admin: true);
        }

        RateLimiter::clear($throttleKey);
        RateLimiter::clear($accountKey);
        $request->session()->regenerate();

        return redirect()->intended(route('core.portal'));
    }

    /**
     * The accounts of the employee login (JSON): the browser's own history that may still sign in (`known`, ログインIDs),
     * and one page of the other accounts matching `q` (all, by reading, when empty).
     */
    public function accounts(Request $request): JsonResponse
    {
        $known = $request->query('known');
        $known = is_string($known) ? explode(',', $known) : [];

        return response()
            ->json(LoginDirectory::search(
                mb_substr((string) (is_string($q = $request->query('q')) ? $q : ''), 0, LoginDirectory::MAX_QUERY, 'UTF-8'),
                array_map('strval', $known),
                (int) $request->query('offset', '0'),
            ))
            ->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->signOut($request);

        // ログアウト leaves this device: no account stays kept for アカウントの切り替え
        return redirect()->route('login')->withCookie(DeviceAccounts::clear());
    }

    /** Signs the checked account in on a new session id (no session fixation); the password hash is renewed if due. */
    private function signIn(Request $request, User $user, string $password): void
    {
        $guard = self::guard();
        $guard->getProvider()->rehashPasswordIfRequired($user, ['password' => $password]);

        $guard->login($user, $request->boolean('remember'));
        $request->session()->regenerate();
    }

    /** The session guard of the system's users (`web`). */
    public static function guard(): SessionGuard
    {
        $guard = Auth::guard('web');

        return $guard instanceof SessionGuard ? $guard : throw new LogicException('The web guard must be a session guard.');
    }

    private function failed(string $field, string $message, bool $admin = false): RedirectResponse
    {
        $response = back()->withErrors([$field => $message]);

        return $admin
            ? $response->withInput(['email' => request()->input('email'), 'form' => 'admin'])
            : $response->withInput(['login' => request()->input('login'), 'form' => 'employee']);
    }

    private static function tooMany(int $seconds): string
    {
        return "ログインの試行回数が多すぎます。{$seconds}秒後にもう一度お試しください。";
    }

    private function signOut(Request $request): void
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
