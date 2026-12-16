<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Core\Application\Notifications\Notice;
use Modules\Core\Application\Notifications\Notifier;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Domain\RegistrationInput;
use Modules\PartnerPortal\Domain\RegistrationMethod;
use Modules\PartnerPortal\Models\PartnerAccount;
use Modules\PartnerPortal\Models\PartnerRegistrationLock;
use Modules\PartnerPortal\Notifications\RegistrationCodeMail;
use Modules\Sales\Models\Invoice;

/**
 * はじめてご利用の方 (user 2026-12-11, rule PP-14): a 取引先 makes its own account of the 取引先ポータル — nothing has to be
 * sent to it for that. It proves who it is with its 取引先コード (printed on its documents), the 請求書番号 of any of
 * its 請求書 dated from January 2026 on and that 請求書's 今回御買上額(税抜) (user 2026-12-12; 送付 does not matter — most
 * 請求書 of 2026 are still 「未」 in the data; leading zeros of the number may be left out). The only way since
 * 2026-12-12 (the お支払い and 初回ログインコード ways were removed). Three wrong entries in a row lock the 取引先's
 * 新規登録 until an administrator unlocks it on the 取引先's page (`PartnerRegistrationLock`). It opens only the first
 * account of a 取引先 (later people come by an administrator). Then the e-mail address is confirmed with a 6-digit 確認番号 and
 * the person chooses the password; administrators get a 通知 of every registration and of every lock.
 */
final class PartnerRegistration
{
    public const NOTIFICATION = 'partner-portal.registered';

    /** The first 請求日 of a 請求書 that proves a 取引先 (user 2026-12-12). */
    public const INVOICES_FROM = '2026-01-01';

    /** How long a 確認番号 (e-mail) is valid, and how many wrong tries it takes. */
    public const EMAIL_CODE_MINUTES = 15;

    public const EMAIL_CODE_TRIES = 5;

    public function __construct(private readonly Notifier $notifier) {}

    /** Wrong 確認 entries in a row that lock a 取引先's 新規登録 (user 2026-12-12). */
    public const MAX_FAILURES = 3;

    public const LOCKED = '入力内容を3回確認できなかったため、新規登録を停止しました。お手数ですが、当社の担当者までご連絡ください。';

    public const LAST_TRY = 'あと1回確認できないと、新規登録が停止されます。';

    /** The 得意先 a 取引先コード names (null: no such 得意先). */
    public function customer(string $partnerCode): ?Partner
    {
        return self::partner($partnerCode);
    }

    public function isLocked(Partner $partner): bool
    {
        return PartnerRegistrationLock::query()->where('partner_id', $partner->id)->whereNotNull('locked_at')->exists();
    }

    /**
     * A wrong 確認 for the 取引先: counted; the third in a row locks its 新規登録 and tells the administrators.
     *
     * @return int the tries left (0 = locked)
     */
    public function recordFailure(Partner $partner, ?string $staffUrl): int
    {
        $lock = PartnerRegistrationLock::query()->createOrFirst(['partner_id' => $partner->id]);
        $query = PartnerRegistrationLock::query()->whereKey($lock->id);
        $query->clone()->increment('failed_attempts');
        $left = max(0, self::MAX_FAILURES - (int) $query->clone()->value('failed_attempts'));
        if ($left > 0) {
            return $left;
        }

        // one request locks it (two at once: the other finds it locked already)
        if ($query->clone()->whereNull('locked_at')->update(['locked_at' => now()]) === 1) {
            $this->notifier->send(
                Notice::make(self::NOTIFICATION)
                    ->title($partner->name.' の新規登録を停止しました')
                    ->body('取引先ポータルの新規登録で、入力内容を3回確認できませんでした。取引先に確認のうえ、ロックを解除してください。')
                    ->url($staffUrl)
                    ->openLabel('ロックを解除する'),
                $this->notifier->administrators(),
            );
        }

        return 0;
    }

    /** A passed 確認: the count starts again. */
    public function recordSuccess(Partner $partner): void
    {
        PartnerRegistrationLock::query()->where('partner_id', $partner->id)->whereNull('locked_at')->delete();
    }

    /** 新規登録のロックを解除 (administrators, on the 取引先's page). */
    public function unlock(User $actor, Partner $partner): void
    {
        if (! PartnerAccounts::mayManage($actor)) {
            throw ValidationException::withMessages(['partner' => '管理者のみが操作できます。']);
        }
        PartnerRegistrationLock::query()->where('partner_id', $partner->id)->delete();
    }

    /** @param  Partner|string  $partner  the 得意先 (from customer()) or its 取引先コード */
    public function byInvoice(Partner|string $partner, string $number, string $amount): ?RegistrationProof
    {
        $partner = is_string($partner) ? self::partner($partner) : $partner;
        $number = ltrim(RegistrationInput::documentNumber($number), '0');
        $yen = RegistrationInput::yen($amount);
        if ($partner === null || $number === '' || $yen === null || $yen <= 0) {
            return null;
        }

        // "1915" finds "0001915"; the amount is 今回御買上額(税抜)
        $invoice = Invoice::query()
            ->where('customer_id', $partner->id)
            ->where('invoiced_on', '>=', self::INVOICES_FROM)
            ->whereRaw("ltrim(number, '0') = ?", [$number])
            ->where('subtotal', $yen)
            ->first(['id', 'number']);

        return $invoice === null ? null : new RegistrationProof($partner->id, RegistrationMethod::Invoice, '請求書 No.'.$invoice->number);
    }

    /** A 請求書 opens only the first account of a 取引先 (PP-14). */
    public function isOpen(RegistrationProof $proof): bool
    {
        return ! PartnerAccount::query()->where('partner_id', $proof->partnerId)->exists();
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
     * yet — and told to the administrators.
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

    public const CLOSED = 'この取引先はすでに登録されています。ログイン画面からログインするか、当社の担当者にお問い合わせください。';

    public const TAKEN = 'このメールアドレスはすでに登録されています。ログイン画面からログインしてください。';

    private static function partner(string $code): ?Partner
    {
        $code = RegistrationInput::partnerCode($code);
        if ($code === '') {
            return null;
        }

        return Partner::query()
            ->whereRaw('upper(code) = ?', [$code])
            ->where('is_customer', true)
            ->first(['id', 'name']);
    }
}
