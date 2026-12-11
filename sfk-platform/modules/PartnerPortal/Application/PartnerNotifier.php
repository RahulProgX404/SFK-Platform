<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use Modules\PartnerPortal\Domain\PartnerNotificationKind;
use Modules\PartnerPortal\Models\PartnerAccount;
use Modules\PartnerPortal\Models\PartnerNotification;
use Modules\PartnerPortal\Notifications\PartnerNotificationMail;

/**
 * 通知 of the 取引先ポータル (rule PP-07): written for every person of the 取引先 who may sign in (billing kinds: only
 * those with 請求・支払情報を表示) in the caller's transaction, the e-mail copy queued after the commit for those with メール
 * 通知 on, and the 取引先's pulse moved so open pages show it at once. A `once` key tells a condition only once per account.
 */
final class PartnerNotifier
{
    /** @return int how many accounts were told */
    public function send(int $partnerId, PartnerNotificationKind $kind, string $title, ?string $body = null, ?string $url = null, ?string $once = null): int
    {
        if (! PartnerDirectory::hasAccounts($partnerId)) {
            return 0;
        }

        $accounts = PartnerDirectory::recipients($partnerId, $kind->isBilling());
        if ($accounts->isEmpty()) {
            return 0;
        }

        $told = $once === null ? [] : PartnerNotification::query()
            ->whereIn('partner_account_id', $accounts->modelKeys())
            ->where('once_key', $once)
            ->pluck('partner_account_id')->map(fn (mixed $id): int => (int) $id)->all();

        $count = 0;
        foreach ($accounts as $account) {
            if (in_array($account->id, $told, true)) {
                continue;
            }
            PartnerNotification::query()->create([
                'partner_account_id' => $account->id,
                'kind' => $kind,
                'title' => mb_substr($title, 0, 200),
                'body' => $body,
                'url' => $url,
                'once_key' => $once,
            ]);
            if ($account->email_notifications) {
                $account->notify(new PartnerNotificationMail($title, $body, $url));
            }
            $count++;
        }

        if ($count > 0) {
            PortalPulse::touch($partnerId);
        }

        return $count;
    }

    public static function unreadCount(PartnerAccount $account): int
    {
        return PartnerNotification::query()->shown()->where('partner_account_id', $account->id)->whereNull('read_at')->count();
    }
}
