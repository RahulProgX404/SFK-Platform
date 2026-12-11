<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Application\Cache\OutsideDataCache;
use Modules\MasterData\Models\Partner;

/**
 * A 初回ログインコード (rule PP-14): issued by an administrator on the 取引先's page for a 取引先 that has no 請求書 /
 * payment to prove itself with (a new 取引先) or for one more person of it. Kept as a hash only, valid 30 days, used once;
 * issuing a new one revokes the one before.
 *
 * @property int $id
 * @property int $partner_id
 * @property string $code_hash
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property Carbon|null $revoked_at
 * @property int|null $used_by_account_id
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property-read Partner $partner
 */
final class PartnerSignupCode extends Model implements OutsideDataCache
{
    protected $fillable = ['partner_id', 'code_hash', 'expires_at', 'created_by'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Not used, not revoked, not expired.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public static function hashOf(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
