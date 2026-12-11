<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\PartnerPortal\Application\AccessLog;
use Modules\PartnerPortal\Application\PartnerAccounts;
use Modules\PartnerPortal\Application\PartnerRegistration;
use Modules\PartnerPortal\Application\RegistrationProof;
use Modules\PartnerPortal\Domain\RegistrationInput;
use Modules\PartnerPortal\Domain\RegistrationMethod;
use Modules\PartnerPortal\Models\PartnerAccessLog;

/**
 * はじめてご利用の方 (user 2026-12-11, rule PP-14), three short steps for anyone: 1 確認 — 取引先コード with what the 取引先
 * has in hand (a 請求書, a payment of the company, or a 初回ログインコード), 2 メールアドレス — a 確認番号 goes there,
 * 3 パスワード — the 確認番号 and the password, then the portal opens. A failed 確認 never says which entry was wrong;
 * attempts are slowed down per 取引先コード and per IP (never a lock: nobody can lock a 取引先 out). The state between
 * the steps lives in the session for 30 minutes.
 */
final class PortalRegistrationController
{
    public const SESSION = 'partner.signup';

    public const FAILED = '入力された内容を確認できませんでした。お手元の書類をご確認のうえ、もう一度入力してください。';

    public const SLOW_DOWN = '入力の回数が多すぎます。しばらく時間をおいてから、もう一度お試しください。';

    /** Wrong 確認 per 取引先コード (15 minutes) and per IP (an hour). */
    private const TRIES_PER_CODE = 5;

    private const TRIES_PER_IP = 20;

    public function __construct(private readonly PartnerRegistration $registration) {}

    /** Step 1: what do you have in hand? */
    public function start(Request $request): View|RedirectResponse
    {
        if (Auth::guard('partner')->check()) {
            return redirect()->route('partner.home');
        }

        return view('partner-portal::auth.start');
    }

    public function proofForm(string $method): View|RedirectResponse
    {
        if (Auth::guard('partner')->check()) {
            return redirect()->route('partner.home');
        }

        return view('partner-portal::auth.start-proof', ['method' => RegistrationMethod::from($method)]);
    }

    public function proof(Request $request, string $method): RedirectResponse
    {
        $method = RegistrationMethod::from($method);
        $data = $request->validate(match ($method) {
            RegistrationMethod::Invoice => ['partner_code' => ['required', 'string', 'max:64'], 'number' => ['required', 'string', 'max:64'], 'amount' => ['required', 'string', 'max:32']],
            RegistrationMethod::Payment => ['partner_code' => ['required', 'string', 'max:64'], 'paid_on' => ['required', 'date_format:Y-m-d'], 'amount' => ['required', 'string', 'max:32']],
            RegistrationMethod::Code => ['partner_code' => ['required', 'string', 'max:64'], 'signup_code' => ['required', 'string', 'max:32']],
        }, [], [
            'partner_code' => '取引先コード', 'number' => '請求書番号', 'amount' => $method === RegistrationMethod::Payment ? 'お支払額' : '今回御請求額',
            'paid_on' => 'お支払日', 'signup_code' => '初回ログインコード',
        ]);

        $keys = ['pp-signup:code:'.RegistrationInput::partnerCode($data['partner_code']), 'pp-signup:ip:'.$request->ip()];
        if (RateLimiter::tooManyAttempts($keys[0], self::TRIES_PER_CODE) || RateLimiter::tooManyAttempts($keys[1], self::TRIES_PER_IP)) {
            return back()->withInput($request->except('signup_code'))->withErrors(['partner_code' => self::SLOW_DOWN]);
        }

        $proof = match ($method) {
            RegistrationMethod::Invoice => $this->registration->byInvoice($data['partner_code'], $data['number'], $data['amount']),
            RegistrationMethod::Payment => $this->registration->byPayment($data['partner_code'], $data['paid_on'], $data['amount']),
            RegistrationMethod::Code => $this->registration->byCode($data['partner_code'], $data['signup_code']),
        };

        if ($proof === null) {
            RateLimiter::hit($keys[0], 15 * 60);
            RateLimiter::hit($keys[1], 60 * 60);

            return back()->withInput($request->except('signup_code'))->withErrors(['partner_code' => self::FAILED]);
        }

        RateLimiter::clear($keys[0]);
        if (! $this->registration->isOpen($proof)) {
            return back()->withInput($request->except('signup_code'))->withErrors(['partner_code' => PartnerRegistration::CLOSED]);
        }

        $request->session()->regenerate();
        $request->session()->put(self::SESSION, ['proof' => $proof->toArray(), 'at' => now()->timestamp]);

        return redirect()->route('partner.signup.email');
    }

    /** Step 2: the e-mail address. */
    public function emailForm(Request $request): View|RedirectResponse
    {
        $proof = $this->proofOf($request);
        if ($proof === null) {
            return $this->expired();
        }

        return view('partner-portal::auth.start-email', [
            'partner' => $this->registration->partnerName($proof),
            'email' => $request->session()->get(self::SESSION.'.email'),
        ]);
    }

    public function sendEmail(Request $request): RedirectResponse
    {
        $proof = $this->proofOf($request);
        if ($proof === null) {
            return $this->expired();
        }

        $data = $request->validate([
            'email' => ['required', 'email', 'max:191', Rule::unique('partner_accounts', 'email')],
        ], ['email.unique' => PartnerRegistration::TAKEN], ['email' => 'メールアドレス']);
        $email = mb_strtolower(trim($data['email']));

        return $this->mailCode($request, $proof, $email) ?? redirect()->route('partner.signup.confirm');
    }

    public function resend(Request $request): RedirectResponse
    {
        $proof = $this->proofOf($request);
        $email = $request->session()->get(self::SESSION.'.email');
        if ($proof === null || ! is_string($email)) {
            return $this->expired();
        }

        return $this->mailCode($request, $proof, $email, back: true)
            ?? redirect()->route('partner.signup.confirm')->with('status', '確認番号をもう一度送信しました。');
    }

    /** Step 3: the 確認番号 and the password. */
    public function confirmForm(Request $request): View|RedirectResponse
    {
        $proof = $this->proofOf($request);
        $email = $request->session()->get(self::SESSION.'.email');
        if ($proof === null) {
            return $this->expired();
        }
        if (! is_string($email)) {
            return redirect()->route('partner.signup.email');
        }

        return view('partner-portal::auth.start-confirm', ['partner' => $this->registration->partnerName($proof), 'email' => $email]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $proof = $this->proofOf($request);
        $state = (array) $request->session()->get(self::SESSION, []);
        if ($proof === null) {
            return $this->expired();
        }
        if (! is_string($state['email'] ?? null)) {
            return redirect()->route('partner.signup.email');
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:16'],
            'password' => ['required', 'confirmed', PartnerAccounts::passwordRule()],
        ], [], ['code' => '確認番号', 'password' => 'パスワード']);

        if ((int) ($state['code_expires'] ?? 0) < now()->timestamp) {
            return back()->withErrors(['code' => '確認番号の有効期限が切れました。「確認番号をもう一度送る」を押してください。']);
        }
        if (! hash_equals((string) ($state['code_hash'] ?? ''), self::codeHash(RegistrationInput::digits($data['code'])))) {
            $tries = (int) ($state['tries'] ?? 0) + 1;
            if ($tries >= PartnerRegistration::EMAIL_CODE_TRIES) {
                $request->session()->forget([self::SESSION.'.code_hash', self::SESSION.'.code_expires', self::SESSION.'.tries']);

                return redirect()->route('partner.signup.email')->withErrors(['email' => '確認番号が正しくありませんでした。もう一度、確認番号を送信してください。']);
            }
            $request->session()->put(self::SESSION.'.tries', $tries);

            return back()->withErrors(['code' => '確認番号が正しくありません。メールに書かれた6桁の数字を入力してください。']);
        }

        $account = $this->registration->complete($proof, $state['email'], $data['password'], PortalAuthController::partnerUrl($proof->partnerId));

        $request->session()->forget(self::SESSION);
        Auth::guard('partner')->login($account);
        $request->session()->regenerate();
        $account->forceFill(['last_login_at' => now()])->saveQuietly();
        AccessLog::record($account, PartnerAccessLog::LOGIN);

        return redirect()->route('partner.home')->with('status', '登録が完了しました。次回からは、メールアドレスとパスワードでログインできます。');
    }

    private function mailCode(Request $request, RegistrationProof $proof, string $email, bool $back = false): ?RedirectResponse
    {
        $keys = ['pp-signup:mail:'.$proof->partnerId, 'pp-signup:mail-ip:'.$request->ip()];
        if (RateLimiter::tooManyAttempts($keys[0], 5) || RateLimiter::tooManyAttempts($keys[1], 10)) {
            return ($back ? back() : back()->withInput())->withErrors([$back ? 'code' : 'email' => self::SLOW_DOWN]);
        }
        RateLimiter::hit($keys[0], 60 * 60);
        RateLimiter::hit($keys[1], 60 * 60);

        $code = $this->registration->sendEmailCode($proof, $email);
        $request->session()->put(self::SESSION.'.email', $email);
        $request->session()->put(self::SESSION.'.code_hash', self::codeHash($code));
        $request->session()->put(self::SESSION.'.code_expires', now()->addMinutes(PartnerRegistration::EMAIL_CODE_MINUTES)->timestamp);
        $request->session()->put(self::SESSION.'.tries', 0);

        return null;
    }

    private function proofOf(Request $request): ?RegistrationProof
    {
        if (Auth::guard('partner')->check()) {
            return null;
        }
        $state = $request->session()->get(self::SESSION);
        if (! is_array($state) || (int) ($state['at'] ?? 0) < now()->subMinutes(30)->timestamp) {
            return null;
        }

        return RegistrationProof::fromArray($state['proof'] ?? null);
    }

    private function expired(): RedirectResponse
    {
        return redirect()->route('partner.signup')->withErrors(['signup' => '時間が経ったため、最初からやり直してください。']);
    }

    private static function codeHash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
