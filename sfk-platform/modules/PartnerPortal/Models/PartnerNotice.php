<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Application\Cache\OutsideDataCache;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Domain\NoticeAudience;

/**
 * A お知らせ of the 取引先ポータル (rule PP-06): written by administrators, shown to the audience (すべての取引先 / 得意先のみ
 * / 仕入先のみ / 特定の取引先) from 掲載開始 until 掲載終了. Publishing sends its 通知 once (`notified_at`, NoticePublisher —
 * at once, or by the scheduler for a later 掲載開始).
 *
 * @property int $id
 * @property string $title
 * @property string|null $body rich text (HTML of the editor)
 * @property NoticeAudience $audience
 * @property int|null $partner_id
 * @property bool $is_important
 * @property Carbon $published_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $notified_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read Partner|null $partner
 */
final class PartnerNotice extends Model implements OutsideDataCache
{
    protected $fillable = ['title', 'body', 'audience', 'partner_id', 'is_important', 'published_at', 'expires_at'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'audience' => 'all',
        'is_important' => false,
    ];

    protected static function booted(): void
    {
        self::saving(function (self $notice): void {
            $notice->published_at ??= now();
            if ($notice->audience !== NoticeAudience::Partner) {
                $notice->partner_id = null;
            }
            if (auth()->id() !== null) {
                $notice->created_by ??= (int) auth()->id();
                $notice->updated_by = (int) auth()->id();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'audience' => NoticeAudience::class,
            'is_important' => 'boolean',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }

    /**
     * Notices shown now to a 取引先 with these roles.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, Partner $partner): Builder
    {
        return $query
            ->where('published_at', '<=', now())
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(function (Builder $q) use ($partner): void {
                $q->where('audience', NoticeAudience::All->value)
                    ->orWhere(fn (Builder $p) => $p->where('audience', NoticeAudience::Partner->value)->where('partner_id', $partner->id));
                if ($partner->is_customer) {
                    $q->orWhere('audience', NoticeAudience::Customers->value);
                }
                if ($partner->is_supplier) {
                    $q->orWhere('audience', NoticeAudience::Suppliers->value);
                }
            });
    }

    /** 掲載中 / 掲載予定 / 掲載終了 */
    public function statusLabel(): string
    {
        return match (true) {
            $this->published_at->isFuture() => '掲載予定',
            $this->expires_at !== null && ! $this->expires_at->isFuture() => '掲載終了',
            default => '掲載中',
        };
    }

    public function audienceLabel(): string
    {
        return $this->audience === NoticeAudience::Partner
            ? ($this->partner->name ?? NoticeAudience::Partner->label())
            : $this->audience->label();
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
