<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Modules\Core\Application\Cache\OutsideDataCache;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Domain\RegistrationMethod;

/**
 * A person of a customer / supplier who signs in to the 取引先ポータル (/partner, guard `partner`, docs/partner-portal.md).
 * Kept apart from `users` on purpose (rule PP-01): no screen of the company lists them, they cannot open a dashboard
 * and everything they read is narrowed to their own 取引先 (`partner_id`). Created by administrators on the 取引先's page
 * (01. 取引先マスタ → 取引先ポータル, user 2026-12-09) with a first password that the person must replace at the first
 * sign-in (`must_change_password`, as the staff's); 3 wrong passwords in a row lock it (`locked_at`, Core LoginLock)
 * until an administrator unlocks it there. 請求・支払情報を表示 (`can_view_billing`) lets an account see 請求書 / 入金 /
 * 取引明細 / 支払 — off for people who only follow orders and deliveries.
 *
 * @property int $id
 * @property int $partner_id
 * @property string $name
 * @property string $email
 * @property string|null $password
 * @property bool $is_active
 * @property bool $can_view_billing
 * @property bool $email_notifications
 * @property bool $must_change_password the password was set by an administrator: replaced at the next sign-in
 * @property int $failed_login_attempts
 * @property Carbon|null $locked_at
 * @property Carbon|null $password_set_at
 * @property Carbon|null $last_login_at
 * @property RegistrationMethod|null $registered_via the 取引先 registered it itself (PP-14); null = an administrator made it
 * @property string|null $registration_proof what proved it, e.g. 「請求書 No.2026-0012」
 * @property Carbon|null $email_verified_at
 * @property int|null $created_by
 * @property-read Partner $partner
 */
final class PartnerAccount extends Authenticatable implements OutsideDataCache
{
    use Notifiable;

    protected $fillable = ['partner_id', 'name', 'email', 'is_active', 'can_view_billing', 'email_notifications'];

    protected $hidden = ['password', 'remember_token'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_active' => true,
        'can_view_billing' => true,
        'email_notifications' => true,
        'must_change_password' => true,
        'failed_login_attempts' => 0,
    ];

    protected static function booted(): void
    {
        self::saving(function (self $account): void {
            $account->email = mb_strtolower(trim($account->email));
        });
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'can_view_billing' => 'boolean',
            'email_notifications' => 'boolean',
            'must_change_password' => 'boolean',
            'failed_login_attempts' => 'integer',
            'locked_at' => 'datetime',
            'password_set_at' => 'datetime',
            'last_login_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'registered_via' => RegistrationMethod::class,
        ];
    }

    /** May sign in: active and with a password (a lock is checked at the sign-in, LoginLock). */
    public function canSignIn(): bool
    {
        return $this->is_active && $this->password !== null;
    }

    /** 停止中 / ロック中 / 初回ログイン待ち / 利用中 */
    public function statusLabel(): string
    {
        return match (true) {
            ! $this->is_active => '停止中',
            $this->locked_at !== null => 'ロック中',
            $this->must_change_password => '初回ログイン待ち',
            default => '利用中',
        };
    }

    /** Colour of the status badge. */
    public function statusTone(): string
    {
        return match ($this->statusLabel()) {
            '利用中' => 'success',
            '初回ログイン待ち' => 'info',
            default => 'danger',
        };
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

    /** @return HasMany<PartnerNotification, $this> */
    public function portalNotifications(): HasMany
    {
        return $this->hasMany(PartnerNotification::class)->latest('id');
    }
}
