<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Core\Application\Notifications\Notice;
use Modules\Core\Application\Notifications\Notifier;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Domain\DocumentPublication;
use Modules\PartnerPortal\Domain\RegistrationInput;
use Modules\PartnerPortal\Domain\RegistrationMethod;
use Modules\PartnerPortal\Models\PartnerAccount;
use Modules\PartnerPortal\Models\PartnerSignupCode;
use Modules\PartnerPortal\Notifications\RegistrationCodeMail;
use Modules\Purchasing\Models\PaymentLine;
use Modules\Sales\Models\Invoice;

/**
 * はじめてご利用の方 (user 2026-12-11, rule PP-14): a 取引先 makes its own account of the 取引先ポータル — nothing has to be
 * sent to it for that. It proves who it is with its 取引先コード (printed on its documents) and
 *  - 得意先: the 請求書番号 and 今回御請求額 of a 請求書 it received in the last 6 months (published, PP-02),
 *  - 仕入先: the date and amount of a payment of the company to it in the last 6 months,
 *  - a new 取引先 (nothing of the above yet) or one more person: a 初回ログインコード an administrator issued.
 * The amount is the secret; 0 and round amounts prove nothing. 請求書 / payment open only the first account of a 取引先
 * (later people come by a code or an administrator). Then the e-mail address is confirmed with a 6-digit 確認番号 and
 * the person chooses the password; administrators get a 通知 of every registration. Wrong attempts are slowed down
 * (PortalRegistrationController), never locked, so nobody can lock a 取引先 out.
 */
final class PartnerRegistration
{
    public const NOTIFICATION = 'partner-portal.registered';

    /** How far back a 請求書 / payment proves a 取引先. */
    public const MONTHS = 6;

    /** How long a 初回ログインコード is valid. */
    public const CODE_DAYS = 30;

    /** How long a 確認番号 (e-mail) is valid, and how many wrong tries it takes. */
    public const EMAIL_CODE_MINUTES = 15;

    public const EMAIL_CODE_TRIES = 5;

    public function __construct(private readonly Notifier $notifier) {}

    public function byInvoice(string $partnerCode, string $number, string $amount): ?RegistrationProof
    {
        $partner = self::partner($partnerCode, customer: true);
        $number = RegistrationInput::documentNumber($number);
        $yen = RegistrationInput::yen($amount);
        if ($partner === null || $number === '' || $yen === null || ! RegistrationInput::provingAmount($yen)) {
            return null;
        }

        $invoice = Invoice::query()
            ->where('customer_id', $partner->id)
            ->whereIn('send_status', DocumentPublication::PUBLISHED)
            ->where('invoiced_on', '>=', self::since())
            ->where('number', $number)
            ->where('billed_total', $yen)
            ->first(['id', 'number']);

        return $invoice === null ? null : new RegistrationProof($partner->id, RegistrationMethod::Invoice, '請求書 No.'.$invoice->number);
    }

    public function byPayment(string $partnerCode, string $date, string $amount): ?RegistrationProof
    {
        $partner = self::partner($partnerCode, supplier: true);
        $yen = RegistrationInput::yen($amount);
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', trim($date));
        if ($partner === null || $yen === null || ! RegistrationInput::provingAmount($yen) || $day === false || $day < self::since()) {
            return null;
        }

        $day = $day->format('Y-m-d');
        $found = PaymentLine::query()
            ->where('supplier_id', $partner->id)
            ->where('amount', $yen)
            ->where(fn ($query) => $query->whereDate('withdrawn_on', $day)
                ->orWhere(fn ($open) => $open->whereNull('withdrawn_on')->whereHas('payment', fn ($payment) => $payment->whereDate('paid_on', $day))))
            ->exists();

        return $found ? new RegistrationProof($partner->id, RegistrationMethod::Payment, 'お支払い '.str_replace('-', '/', $day)) : null;
    }

    public function byCode(string $partnerCode, string $code): ?RegistrationProof
    {
        $partner = self::partner($partnerCode);
        $code = RegistrationInput::code($code);
        if ($partner === null || strlen($code) !== RegistrationInput::CODE_LENGTH) {
            return null;
        }

        $hash = PartnerSignupCode::hashOf($code);
        $signup = PartnerSignupCode::query()->usable()->where('partner_id', $partner->id)->get()
            ->first(fn (PartnerSignupCode $candidate): bool => hash_equals($candidate->code_hash, $hash));

        return $signup === null ? null : new RegistrationProof($partner->id, RegistrationMethod::Code, '初回ログインコード', $signup->id);
    }

    /** 請求書 / payment open only the first account of a 取引先 (PP-14). */
    public function isOpen(RegistrationProof $proof): bool
    {
        return ! $proof->method->onlyFirstAccount() || ! PartnerAccount::query()->where('partner_id', $proof->partnerId)->exists();
    }

    public function partnerName(RegistrationProof $proof): string
    {
        return (string) Partner::query()->whereKey($proof->partnerId)->value('name');
    }

    /** Sends the 確認番号 to the address; returns it (kept by the caller as a hash). */
    public function sendEmailCode(RegistrationProof $proof, string $email): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Notification::route('mail', $email)->notify(new RegistrationCodeMail($this->partnerName($proof), $code));

        return $code;
    }

    /**
     * Makes the account (the e-mail address confirmed): checked again inside the transaction — the 取引先 has no account
     * yet (請求書 / payment), the 初回ログインコード is still usable — and told to the administrators.
     */
    public function complete(RegistrationProof $proof, string $email, string $password, ?string $staffUrl): PartnerAccount
    {
        $account = DB::transaction(function () use ($proof, $email, $password): PartnerAccount {
            $partner = Partner::query()->whereKey($proof->partnerId)->lockForUpdate()->firstOrFail();
            if (! $this->isOpen($proof)) {
                throw ValidationException::withMessages(['email' => self::CLOSED]);
            }
            if (PartnerAccount::query()->where('email', mb_strtolower(trim($email)))->exists()) {
                throw ValidationException::withMessages(['email' => self::TAKEN]);
            }
            $signup = null;
            if ($proof->method === RegistrationMethod::Code) {
                $signup = PartnerSignupCode::query()->usable()->where('partner_id', $partner->id)->lockForUpdate()->find($proof->signupCodeId);
                if ($signup === null) {
                    throw ValidationException::withMessages(['email' => '初回ログインコードが使えなくなりました。当社の担当者にお問い合わせください。']);
                }
            }

            $account = new PartnerAccount([
                'partner_id' => $partner->id,
                // the portal shows no person's name (PP-13); the staff see the company until they name the person
                'name' => mb_substr((string) $partner->name, 0, 64),
                'email' => $email,
                'can_view_billing' => true,
            ]);
            $account->forceFill([
                'password' => $password,
                'must_change_password' => false,
                'password_set_at' => now(),
                'email_verified_at' => now(),
                'registered_via' => $proof->method,
                'registration_proof' => mb_substr($proof->proof, 0, 120),
            ])->save();

            $signup?->forceFill(['used_at' => now(), 'used_by_account_id' => $account->id])->save();

            return $account;
        });

        $partner = $account->partner;
        $this->notifier->send(
            Notice::make(self::NOTIFICATION)
                ->title($partner->name.' が取引先ポータルに登録しました')
                ->body('メールアドレス: '.$account->email.'（'.$proof->method->label().'：'.$proof->proof.'）')
                ->url($staffUrl)
                ->openLabel('取引先を開く'),
            $this->notifier->administrators(),
        );

        return $account;
    }

    /**
     * 初回ログインコードを発行 (administrators, on the 取引先's page): the one before stops working.
     *
     * @return array{code: string, expires_at: Carbon}
     */
    public function issueCode(User $actor, Partner $partner): array
    {
        if (! PartnerAccounts::mayManage($actor) || ! ($partner->is_customer || $partner->is_supplier)) {
            throw ValidationException::withMessages(['code' => '管理者のみが操作できます。']);
        }

        $code = RegistrationInput::newCode();
        $signup = DB::transaction(function () use ($actor, $partner, $code): PartnerSignupCode {
            PartnerSignupCode::query()->usable()->where('partner_id', $partner->id)->update(['revoked_at' => now()]);

            return PartnerSignupCode::query()->create([
                'partner_id' => $partner->id,
                'code_hash' => PartnerSignupCode::hashOf($code),
                'expires_at' => now()->addDays(self::CODE_DAYS)->endOfDay(),
                'created_by' => $actor->id,
            ]);
        });

        return ['code' => RegistrationInput::formatCode($code), 'expires_at' => $signup->expires_at];
    }

    public const CLOSED = 'この取引先はすでに登録されています。ログイン画面からログインするか、当社の担当者にお問い合わせください。';

    public const TAKEN = 'このメールアドレスはすでに登録されています。ログイン画面からログインしてください。';

    private static function partner(string $code, bool $customer = false, bool $supplier = false): ?Partner
    {
        $code = RegistrationInput::partnerCode($code);
        if ($code === '') {
            return null;
        }

        return Partner::query()
            ->whereRaw('upper(code) = ?', [$code])
            ->when($customer, fn ($query) => $query->where('is_customer', true))
            ->when($supplier, fn ($query) => $query->where('is_supplier', true))
            ->when(! $customer && ! $supplier, fn ($query) => $query->where(fn ($roles) => $roles->where('is_customer', true)->orWhere('is_supplier', true)))
            ->first(['id', 'name', 'is_customer', 'is_supplier']);
    }

    private static function since(): DateTimeImmutable
    {
        return new DateTimeImmutable('today -'.self::MONTHS.' months');
    }
}
