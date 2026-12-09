<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Core\Application\Cache\OutsideDataCache;
use Modules\MasterData\Models\Partner;

/**
 * The ONE message chat of a 取引先 with the company (user, 2026-12-08; rule PP-05): every person of the 取引先 writes in
 * it, and any administrator of the company answers. `last_sender` partner ⇒ the chat waits for the company's reply
 * (返信待ち); read marks are shared per side (staff_read_at: some administrator read it; partner_read_at: someone of
 * the 取引先 did).
 *
 * @property int $id
 * @property int $partner_id
 * @property Carbon|null $last_message_at
 * @property string|null $last_sender
 * @property Carbon|null $partner_read_at
 * @property Carbon|null $staff_read_at
 * @property-read Partner $partner
 */
final class PartnerThread extends Model implements OutsideDataCache
{
    public const FROM_PARTNER = 'partner';

    public const FROM_STAFF = 'staff';

    protected $fillable = ['partner_id', 'last_message_at', 'last_sender', 'partner_read_at', 'staff_read_at'];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'partner_read_at' => 'datetime',
            'staff_read_at' => 'datetime',
        ];
    }

    public function awaitsReply(): bool
    {
        return $this->last_sender === self::FROM_PARTNER;
    }

    public function isUnreadByStaff(): bool
    {
        return $this->last_sender === self::FROM_PARTNER
            && $this->last_message_at !== null
            && ($this->staff_read_at === null || $this->staff_read_at < $this->last_message_at);
    }

    public function isUnreadByPartner(): bool
    {
        return $this->last_sender === self::FROM_STAFF
            && $this->last_message_at !== null
            && ($this->partner_read_at === null || $this->partner_read_at < $this->last_message_at);
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return HasMany<PartnerMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(PartnerMessage::class);
    }
}
