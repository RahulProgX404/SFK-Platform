<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\PartnerPortal\Application\PartnerRegistration;

/** The 確認番号 of はじめてご利用の方 (PP-14), sent right away (not queued: the person is waiting for it). */
final class RegistrationCodeMail extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $partner,
        public readonly string $code,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $company = (string) config('partner-portal.company.name');

        return (new MailMessage)
            ->subject('【'.$company.' 取引先ポータル】確認番号 '.$this->code)
            ->markdown('partner-portal::mail.code', [
                'partner' => $this->partner,
                'code' => $this->code,
                'minutes' => PartnerRegistration::EMAIL_CODE_MINUTES,
                'company' => $company,
            ]);
    }
}
