<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Application\Cache\OutsideDataCache;

/**
 * A message of a 取引先's chat: written by a person of the 取引先 (`partner_account_id`) — to one of its 自社担当者
 * (`to_user_id`) or, null, to all of them (user 2026-12-15) — or by the company (`user_id`: an administrator or a
 * 担当者 of the 取引先), with text and / or one file (on Uploads::disk(), read only through the permission checks of
 * PartnerMessaging).
 *
 * @property int $id
 * @property int $partner_thread_id
 * @property int|null $partner_account_id
 * @property int|null $user_id
 * @property int|null $to_user_id
 * @property string|null $body
 * @property string|null $attachment_path
 * @property string|null $attachment_name
 * @property int|null $attachment_size
 * @property string|null $attachment_mime
 * @property Carbon $created_at
 * @property-read PartnerThread $thread
 * @property-read PartnerAccount|null $account
 * @property-read User|null $user
 * @property-read User|null $recipient
 */
final class PartnerMessage extends Model implements OutsideDataCache
{
    protected $fillable = ['partner_thread_id', 'partner_account_id', 'user_id', 'to_user_id', 'body', 'attachment_path', 'attachment_name', 'attachment_size', 'attachment_mime'];

    protected function casts(): array
    {
        return [
            'attachment_size' => 'integer',
        ];
    }

    public function isFromStaff(): bool
    {
        return $this->user_id !== null || $this->partner_account_id === null;
    }

    public function hasAttachment(): bool
    {
        return $this->attachment_path !== null;
    }

    public function isImage(): bool
    {
        // only the bitmap kinds a browser shows as pictures (never SVG, which can carry script)
        return $this->hasAttachment() && in_array($this->attachment_mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);
    }

    /** @return BelongsTo<PartnerThread, $this> */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(PartnerThread::class, 'partner_thread_id');
    }

    /** @return BelongsTo<PartnerAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(PartnerAccount::class, 'partner_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> the 担当者 the 取引先 wrote to (null: all of them) */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }
}
