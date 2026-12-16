<?php

declare(strict_types=1);

namespace Modules\Core\Application\Access;

use App\Models\User;
use Modules\Core\Application\Notifications\Notice;
use Modules\Core\Application\Notifications\Notifier;

/**
 * 権限を依頼する (user 2026-12-16, permission denied: "a way back"): a user who may not open a screen or add records
 * asks the administrators, who get a 通知 naming the user, the screen and the reason. Sent from the error page / error
 * box of a 403 (SessionStateController) and from the empty state of a list the user may not add to.
 */
final class AccessRequests
{
    /** 通知 kind (administrators only). */
    public const NOTIFICATION = 'core.access-request';

    public const SENT = '管理者に依頼を送りました。設定されるまで、ほかの画面で作業を続けられます。';

    public function __construct(private readonly Notifier $notifier) {}

    /** @param  string  $url  the screen, a path or an address of this system (anything else becomes /portal) */
    public function send(User $user, string $url, ?string $reason = null, ?string $what = null): void
    {
        $host = parse_url($url, PHP_URL_HOST);
        $local = str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_starts_with($url, '/\\');
        if (! $local && (! is_string($host) || $host !== request()->getHost())) {
            $url = url('/portal');
        }
        $reason = trim((string) $reason);

        $this->notifier->send(
            Notice::make(self::NOTIFICATION)
                ->title($user->name.'さんから権限の依頼')
                ->body(($what !== null ? '依頼: '.$what."\n" : '').'画面: '.$url.($reason !== '' ? "\n理由: ".$reason : '')
                    ."\nユーザー管理、またはアプリの設定 → アクセス権で設定できます。")
                ->url($url)
                ->openLabel('画面を開く'),
            $this->notifier->administrators(),
            $user,
        );
    }
}
