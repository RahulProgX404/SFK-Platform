<?php

declare(strict_types=1);

namespace Modules\Core\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Application\Cache\OutsideDataCache;
use Modules\Core\Domain\Portal\PortalNoticeAudience;

/**
 * A お知らせ of /portal (user, 2026-12-08): written by administrators (共通管理 → お知らせ), shown from 掲載開始 until
 * 掲載終了 — 重要 ones with a red mark, 固定 ones first — to its 公開先 (user, 2026-12-10): 社内 = every signed-in employee
 * on /portal (PortalNotices), 取引先 = the 取引先ポータル's お知らせ, 全員 = both.
 *
 * @property int $id
 * @property string $title
 * @property string|null $body rich text (HTML of the editor)
 * @property bool $is_important
 * @property bool $is_pinned
 * @property PortalNoticeAudience $audience
 * @property Carbon $published_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $notified_at its 通知 went out (PortalNoticePublisher)
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read User|null $creator
 */
final class PortalNotice extends Model implements OutsideDataCache
{
    protected $fillable = ['title', 'body', 'is_important', 'is_pinned', 'audience', 'published_at', 'expires_at'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_important' => false,
        'is_pinned' => false,
        'audience' => 'company',
    ];

    protected static function booted(): void
    {
        self::creating(function (self $notice): void {
            $notice->published_at ??= now();
            $notice->created_by ??= auth()->id() === null ? null : (int) auth()->id();
        });
        self::saving(function (self $notice): void {
            if (auth()->id() !== null) {
                $notice->updated_by = (int) auth()->id();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_important' => 'boolean',
            'is_pinned' => 'boolean',
            'audience' => PortalNoticeAudience::class,
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }

    /** Shown now: published and not expired. */
    public function isVisibleAt(Carbon $now): bool
    {
        return $this->published_at <= $now && ($this->expires_at === null || $this->expires_at > $now);
    }

    /** 掲載中 / 掲載予定 / 掲載終了 */
    public function statusLabel(?Carbon $now = null): string
    {
        $now ??= now();

        return match (true) {
            $this->published_at > $now => '掲載予定',
            $this->expires_at !== null && $this->expires_at <= $now => '掲載終了',
            default => '掲載中',
        };
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
