<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Application\Cache\OutsideDataCache;
use Modules\MasterData\Models\Partner;

/**
 * What the people of a 取引先 did on the portal (rule PP-08): sign-ins and downloads of 納品書 / 請求書 / CSV — so the
 * company knows that an invoice was received (取引先ポータル → アクティビティ). Kept for a year (PortalHousekeeping).
 *
 * @property int $id
 * @property int $partner_id
 * @property int|null $partner_account_id
 * @property string $action
 * @property string|null $subject
 * @property string|null $ip
 * @property Carbon $created_at
 * @property-read PartnerAccount|null $account
 * @property-read Partner $partner
 */
final class PartnerAccessLog extends Model implements OutsideDataCache
{
    public const UPDATED_AT = null;

    public const LOGIN = 'login';

    public const DOWNLOAD = 'download';

    public const EXPORT = 'export';

    protected $fillable = ['partner_id', 'partner_account_id', 'action', 'subject', 'ip'];

    public function actionLabel(): string
    {
        return match ($this->action) {
            self::LOGIN => 'ログイン',
            self::DOWNLOAD => 'ダウンロード',
            self::EXPORT => 'CSV出力',
            default => $this->action,
        };
    }

    /** @return BelongsTo<PartnerAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(PartnerAccount::class, 'partner_account_id');
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
