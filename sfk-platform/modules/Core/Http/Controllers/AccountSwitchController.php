<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Modules\Core\Application\Auth\DeviceAccounts;
use Modules\Core\Application\Auth\LoginDirectory;
use Modules\Core\Application\Auth\LoginHint;
use Modules\Core\Application\Auth\LoginLock;
use Modules\Core\Domain\Auth\LoginId;

/**
 * アカウントの切り替え (login.md, 2026-12-03): the user menu of every dashboard opens the employee account selector over
 * the page (an embedded /account/switch, core::filament.account-switch-script; without the script the page itself).
 * The selected account must be proved with its own password, checked here on the server; only then is the signed-in
 * user signed out on this device (its session emptied, the remember-me cookie dropped), a new session id and CSRF
 * token made and the other account signed in — a sign-in like the login page's, never an impersonation, and nothing of
 * the first account's session is kept. A wrong password changes nothing: the user stays signed in as before.
 *
 * An account this device keeps signed in (ログインしたままにする, `DeviceAccounts`, user 2026-12-03) is switched to with one
 * tap, without its password: its own remember token and password digest from the encrypted cookie are checked against
 * the database instead, and it stays kept. ログアウト ends that for every account of the device.
 */
final class AccountSwitchController
{
    private const MAX_ATTEMPTS = 5;

    public function show(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('core::auth.switch', [
            'user' => $user,
            'currentLogin' => $user->isSuperAdmin() ? '' : LoginId::fromEmail($user->email),
            'embedded' => $request->boolean('embed'),
            // ログインIDs this device switches to without a password
            'kept' => DeviceAccounts::logins($request, $user),
        ]);
    }

    public function store(Request $request): RedirectResponse|Response
    {
        $credentials = $request->validate([
            'login' => ['required', 'string', 'max:'.LoginId::MAX_LENGTH],
            'password' => ['nullable', 'string'],
        ], [
            'login.required' => 'アカウントを選択してください。',
        ]);

        /** @var User $current */
        $current = $request->user();
        $loginId = LoginId::normalize((string) $credentials['login']);
        $throttleKey = 'switch|'.$current->id.'|'.$loginId.'|'.$request->ip();
        $embedded = $request->boolean('embed');

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            return $this->failed($embedded, 'ログインの試行回数が多すぎます。'.RateLimiter::availableIn($throttleKey).'秒後にもう一度お試しください。');
        }

        $target = LoginId::isValid($loginId) ? LoginDirectory::resolve($loginId) : null;
        $password = (string) ($credentials['password'] ?? '');

        // a locked account (LoginLock) is not signed in by the switch either, not even one kept on this device
        if ($target !== null && LoginLock::isLocked($target)) {
            RateLimiter::hit($throttleKey);

            return $this->failed($embedded, LoginLock::LOCKED);
        }

        // kept on this device: proved by its own remember token (no password); otherwise by its password
        $kept = $password === '' && $target !== null && DeviceAccounts::allows($request, $target);

        if (! $kept && $password === '') {
            return $this->failed($embedded, 'パスワードを入力してください。');
        }

        if (! $kept && (! LoginDirectory::checkPassword($target, $password) || $target === null)) {
            RateLimiter::hit($throttleKey);
            if ($target === null) {
                return $this->failed($embedded, LoginController::EMPLOYEE_FAILED);
            }
            if (LoginLock::recordFailure($target)) {
                LoginLock::tellAboutUser($target);

                return $this->failed($embedded, LoginLock::LOCKED);
            }

            return $this->failed($embedded, LoginLock::failedMessage(LoginController::EMPLOYEE_FAILED, $target));
        }

        if (! $target->employment_status->canSignIn()) {
            return $this->failed($embedded, LoginController::NOT_ALLOWED);
        }

        RateLimiter::clear($throttleKey);
        LoginLock::recordSuccess($target);
        $destination = route('core.portal');

        if (! $target->is($current)) {
            $guard = LoginController::guard();
            if (! $kept) {
                $guard->getProvider()->rehashPasswordIfRequired($target, ['password' => $password]);
            }

            // the first account leaves this device only (its other devices stay signed in); its session data goes
            $guard->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $guard->login($target, $kept || $request->boolean('remember'));
            $request->session()->regenerate();
        }

        $hint = LoginHint::cookie($loginId);
        $device = $kept || $request->boolean('remember') ? DeviceAccounts::keep($request, $target) : DeviceAccounts::forget($request, $target->id);

        // inside the dialog: the whole window goes to the portal of the new account
        return $embedded
            ? response()->view('core::auth.switched', ['url' => $destination])->withCookie($hint)->withCookie($device)
            : redirect()->to($destination)->withCookie($hint)->withCookie($device);
    }

    private function failed(bool $embedded, string $message): RedirectResponse
    {
        return redirect()
            ->route('core.account.switch', $embedded ? ['embed' => 1] : [])
            ->withErrors(['login' => $message])
            ->withInput(['login' => request()->input('login')]);
    }
}
