<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Application\Cache\OutsideDataCache;
use Modules\PartnerPortal\Domain\PartnerNotificationKind;

/**
 * A 通知 of the 取引先ポータル's bell (PartnerNotifier): one per account, with `once_key` so a condition is told once.
 *
 * @property int $id
 * @property int $partner_account_id
 * @property PartnerNotificationKind $kind
 * @property string $title
 * @property string|null $body
 * @property string|null $url
 * @property string|null $once_key
 * @property Carbon|null $read_at
 * @property Carbon $created_at
 * @property-read PartnerAccount $account
 */
final class PartnerNotification extends Model implements OutsideDataCache
{
    protected $fillable = ['partner_account_id', 'kind', 'title', 'body', 'url', 'once_key', 'read_at'];

    protected function casts(): array
    {
        return [
            'kind' => PartnerNotificationKind::class,
            'read_at' => 'datetime',
        ];
    }

    /**
     * The 通知 the account is shown: without 注文状況 while that page is hidden (partner-portal.orders_enabled, PP-13, as PortalFeatures::ordersShown()) —
     * they would open a page that answers 404.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeShown(Builder $query): Builder
    {
        return config('partner-portal.orders_enabled', false) ? $query : $query->where('kind', '!=', PartnerNotificationKind::OrderStatus->value);
    }

    /** @return BelongsTo<PartnerAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(PartnerAccount::class, 'partner_account_id');
    }
}
