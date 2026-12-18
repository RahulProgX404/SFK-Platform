<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Http\Controllers;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Modules\Core\Application\Audit\SecurityLog;
use Modules\Core\Application\Auth\LoginLock;
use Modules\MasterData\Filament\Resources\Partners\PartnerResource;
use Modules\PartnerPortal\Application\AccessLog;
use Modules\PartnerPortal\Application\NoticeFeed;
use Modules\PartnerPortal\Application\PartnerAccounts;
use Modules\PartnerPortal\Http\Middleware\AuthenticatePartner;
use Modules\PartnerPortal\Models\PartnerAccessLog;
use Modules\PartnerPortal\Models\PartnerAccount;

/**
 * Sign-in of the 取引先ポータル (rule PP-01): e-mail address + password on its own page (/partner/login) — never the
 * staff's account selector. Accounts and their first passwords come from administrators on the 取引先's page (user
 * 2026-12-09, as ユーザー管理 for the staff); a password set there is replaced by the person at the first sign-in
 * (パスワードの変更, `must_change_password`). 5 wrong passwords in a row lock the account (Core LoginLock, user
 * 2026-12-15; staff logins keep 3) until an administrator unlocks it; the administrators are told. Each wrong try says
 * how many are left; the locked page says to contact the company. An address without an account that can sign in
 * (unknown, stopped, no password) gets the same answers, counted in the cache, so the page never tells which addresses
 * exist. Rate limited too (`partner-login`: per address and per IP).
 * There is no self-service reset: a forgotten password is reset by the company. After the sign-in: お知らせ when there
 * is an 未読 one (NoticeFeed, user 2026-12-10), else the page asked for, else the home page.
 */
final class PortalAuthController
{
    public const FAILED = 'メールアドレスまたはパスワードが正しくありません。';

    public const NOT_ALLOWED = 'このアカウントではログインできません。';

    /** Wrong passwords in a row before the account is locked (user 2026-12-15). */
    public const MAX_FAILURES = 5;

    /** How long the wrong tries of an address without an account are counted. */
    private const PHANTOM_DAYS = 7;

    private static ?string $dummyHash = null;

    public function create(): View|RedirectResponse
    {
        if (Auth::guard('partner')->check()) {
            return redirect()->route('partner.home');
        }

        return view('partner-portal::auth.login');
    }

    public function store(Request $request, NoticeFeed $notices): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:191'],
            'password' => ['required', 'string', 'max:255'],
        ], [], ['email' => 'メールアドレス', 'password' => 'パスワード']);

        $email = mb_strtolower(trim($data['email']));
        $account = PartnerAccount::query()->where('email', $email)->first();
        $failed = fn (string $message): RedirectResponse => back()->withInput($request->only('email'))->withErrors(['email' => $message]);

        // ログインのロック: not even the right password signs in until an administrator unlocks the account
        if ($account !== null && LoginLock::isLocked($account)) {
            return $failed(self::lockedMessage());
        }

        // no account that could be locked: the same answers as one, counted for the address
        if ($account === null || ! $account->canSignIn()) {
            if (self::phantomFailures($email) >= self::MAX_FAILURES) {
                return $failed(self::lockedMessage());
            }
            if ($account === null || $account->password === null) {
                // the same work as a password check, so an unknown address takes as long
                Hash::check($data['password'], self::$dummyHash ??= Hash::make('sfk-partner-portal'));
            } elseif (Hash::check($data['password'], $account->password)) {
                // a stopped account with its right password
                return $failed(self::NOT_ALLOWED);
            }
            $count = self::recordPhantomFailure($email);
            SecurityLog::record(SecurityLog::LOGIN_FAILED, ['account' => 'partner_accounts', 'account_id' => $account?->getKey(), 'reason' => $account === null ? 'unknown_email' : 'stopped']);

            return $failed($count >= self::MAX_FAILURES ? self::lockedMessage() : self::failedMessage(self::MAX_FAILURES - $count));
        }

        if (! Hash::check($data['password'], (string) $account->password)) {
            if (LoginLock::recordFailure($account, self::MAX_FAILURES)) {
                LoginLock::tellAdministrators($account->partner->name.' '.$account->name.' 様（取引先ポータル）', self::partnerPageUrl($account), self::MAX_FAILURES);

                return $failed(self::lockedMessage());
            }

            return $failed(self::failedMessage(LoginLock::remaining($account, self::MAX_FAILURES)));
        }

        LoginLock::recordSuccess($account);
        Auth::guard('partner')->login($account, $request->boolean('remember'));
        $request->session()->regenerate();
        AuthenticatePartner::rememberPassword($request, $account);
        $account->forceFill(['last_login_at' => now()])->saveQuietly();
        AccessLog::record($account, PartnerAccessLog::LOGIN);

        // only a portal page asked for before the sign-in — never Laravel's `url.intended`, which holds the staff
        // pages (/erp …) and sent the 取引先 on to the staff /login (bug 2026-12-10)
        $intended = $request->session()->pull(AuthenticatePartner::INTENDED);

        // the first password is an administrator's: replaced before anything else
        if ($account->must_change_password) {
            return redirect()->route('partner.password.change');
        }

        // an 未読 お知らせ is read first (user 2026-12-10)
        if ($notices->unreadCount($account, $account->partner) > 0) {
            return redirect()->route('partner.notices');
        }

        return redirect()->to(is_string($intended) && $intended !== '' ? $intended : route('partner.home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('partner')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('partner.login')->with('status', 'ログアウトしました。');
    }

    /** パスワードの変更 at the first sign-in (and after an administrator's パスワード再設定). */
    public function changeForm(Request $request): View|RedirectResponse
    {
        $account = $request->user('partner');
        if (! $account instanceof PartnerAccount || ! $account->must_change_password) {
            return redirect()->route('partner.home');
        }

        return view('partner-portal::auth.change', ['account' => $account]);
    }

    public function change(Request $request, PartnerAccounts $accounts, NoticeFeed $notices): RedirectResponse
    {
        $account = $request->user('partner');
        if (! $account instanceof PartnerAccount || ! $account->must_change_password) {
            return redirect()->route('partner.home');
        }

        $data = $request->validate([
            'password' => [
                'required', 'confirmed', PartnerAccounts::passwordRule(),
                // the administrator's password (which they saw) is never kept
                function (string $attribute, mixed $value, Closure $fail) use ($account): void {
                    if (is_string($value) && Hash::check($value, (string) $account->password)) {
                        $fail('仮パスワードとは別のパスワードを入力してください。');
                    }
                },
            ],
        ], [], ['password' => '新しいパスワード']);

        $accounts->changeOwnPassword($account, $data['password']);
        $request->session()->regenerate();
        // this device stays signed in; any other session of the account ends (S-04)
        AuthenticatePartner::rememberPassword($request, $account);

        // the end of the first sign-in: お知らせ when there is an 未読 one, as after every sign-in
        $next = $notices->unreadCount($account, $account->partner) > 0 ? 'partner.notices' : 'partner.home';

        return redirect()->route($next)->with('status', 'パスワードを変更しました。');
    }

    /** A wrong password: the plain message and the tries left before the lock (user 2026-12-15). */
    public static function failedMessage(int $remaining): string
    {
        return self::FAILED.'あと'.$remaining.'回間違えるとログインできなくなります。';
    }

    /** The lock: the person cannot sign in until the company unlocks the account (user 2026-12-15). */
    public static function lockedMessage(): string
    {
        return 'パスワードを'.self::MAX_FAILURES.'回続けて間違えたため、ログインできなくなりました。お手数ですが、'
            .config('partner-portal.company.name').'までご連絡ください。';
    }

    private static function phantomKey(string $email): string
    {
        return 'partner-portal:login-failures:'.hash('sha256', $email);
    }

    private static function phantomFailures(string $email): int
    {
        return (int) Cache::get(self::phantomKey($email), 0);
    }

    private static function recordPhantomFailure(string $email): int
    {
        $key = self::phantomKey($email);
        Cache::add($key, 0, now()->addDays(self::PHANTOM_DAYS));

        return (int) Cache::increment($key);
    }

    /** The 取引先's page, where ロック解除 is (tab 取引先ポータル). */
    public static function partnerPageUrl(PartnerAccount $account): ?string
    {
        return self::partnerUrl($account->partner_id);
    }

    public static function partnerUrl(int $partnerId): ?string
    {
        try {
            return PartnerResource::getUrl('view', ['record' => $partnerId, 'tab' => 'partner-portal'], panel: 'erp');
        } catch (\Throwable $exception) {
            report($exception); // the notice goes out without the link

            return null;
        }
    }
}
