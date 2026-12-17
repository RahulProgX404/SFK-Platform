<?php

declare(strict_types=1);

namespace Modules\Core\Application\Access;

use App\Models\User;
use Modules\Core\Application\Notifications\Notice;
use Modules\Core\Application\Notifications\Notifier;
use Modules\Core\Domain\Web\PageLink;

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
        // a page of this system only — never a script link (`javascript://<host>/…` passed a host check, S-01) and never
        // another site; the host is the system's own address, not the request's Host header (S-02, security review 2026-12-17)
        $url = PageLink::local($url, (string) parse_url((string) config('app.url'), PHP_URL_HOST)) ?? url('/portal');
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
