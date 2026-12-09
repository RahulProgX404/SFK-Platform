<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\PartnerPortal\Models\PartnerAccount;

/** E-mail copy of a 取引先ポータル 通知 (PartnerNotifier; accounts with メール通知 on), queued after the commit. */
final class PartnerNotificationMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $title,
        public readonly ?string $body,
        public readonly ?string $url,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $company = (string) config('partner-portal.company.name');

        return (new MailMessage)
            ->subject('【'.$company.' 取引先ポータル】'.$this->title)
            ->markdown('partner-portal::mail.message', [
                'name' => $notifiable instanceof PartnerAccount ? $notifiable->name : '',
                'partner' => $notifiable instanceof PartnerAccount ? (string) $notifiable->partner->name : '',
                'title' => $this->title,
                'body' => $this->body,
                'url' => $this->url,
                'openLabel' => 'ポータルで確認する',
                'company' => $company,
                'settingsUrl' => route('partner.account'),
            ]);
    }
}
