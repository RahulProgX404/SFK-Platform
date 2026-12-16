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
        return array_sum(self::unreadByKind($account));
    }

    /**
     * The account's unread 通知 by kind (one query): their sum is the bell's count; 納品書 / 請求書 are the documents
     * published since the account last looked (ホーム's buttons, user 2026-12-15).
     *
     * @return array<string, int> by PartnerNotificationKind value
     */
    public static function unreadByKind(PartnerAccount $account): array
    {
        return PartnerNotification::query()->shown()
            ->where('partner_account_id', $account->id)
            ->whereNull('read_at')
            ->toBase()
            ->selectRaw('kind, count(*) as total')
            ->groupBy('kind')
            ->pluck('total', 'kind')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    /**
     * Unread documents of a kind among the given ones (a page of a list): their ids.
     *
     * @param  list<int>  $ids
     * @return array<int, true>
     */
    public static function unreadDocuments(PartnerAccount $account, PartnerNotificationKind $kind, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return PartnerNotification::query()
            ->where('partner_account_id', $account->id)
            ->whereNull('read_at')
            ->whereIn('once_key', array_map($kind->documentKey(...), $ids))
            ->pluck('once_key')
            ->reduce(function (array $unread, mixed $key) use ($kind): array {
                $unread[(int) substr((string) $key, strlen($kind->value) + 1)] = true;

                return $unread;
            }, []);
    }

    /** The account opened a document (its page or PDF): its 通知 is read, so it is no longer counted as new. */
    public static function markDocumentRead(PartnerAccount $account, PartnerNotificationKind $kind, int $id): void
    {
        PartnerNotification::query()
            ->where('partner_account_id', $account->id)
            ->where('once_key', $kind->documentKey($id))
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
