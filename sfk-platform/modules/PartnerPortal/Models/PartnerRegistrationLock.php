<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Core\Application\Cache\OutsideDataCache;

/**
 * The wrong 確認 entries of a 取引先 at 新規登録 (user 2026-12-12, PP-14) and, from the third in a row, the time its
 * 新規登録 was locked. An administrator's ロック解除 deletes the row.
 *
 * @property int $id
 * @property int $partner_id
 * @property int $failed_attempts
 * @property Carbon|null $locked_at
 */
final class PartnerRegistrationLock extends Model implements OutsideDataCache
{
    protected $fillable = ['partner_id'];

    protected function casts(): array
    {
        return ['failed_attempts' => 'integer', 'locked_at' => 'datetime'];
    }
}
