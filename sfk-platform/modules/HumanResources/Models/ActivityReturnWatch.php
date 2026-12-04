<?php

declare(strict_types=1);

namespace Modules\HumanResources\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Application\Cache\OutsideDataCache;

/**
 * 帰社通知 of the 行先掲示板 (user 2026-12-04): a user waiting to be told that the person of an outing is back. Pressed
 * once per outing and user (unique); notified_at once the 通知 went out. Who may press it:
 * Application\ActivitySchedules\ActivityBoard::canWatch().
 *
 * @property int $id
 * @property int $activity_schedule_id
 * @property int $user_id
 * @property CarbonImmutable|null $notified_at
 * @property-read User $user
 * @property-read ActivitySchedule $outing
 */
final class ActivityReturnWatch extends Model implements OutsideDataCache
{
    protected $table = 'activity_return_watches';

    protected $fillable = ['activity_schedule_id', 'user_id', 'notified_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'activity_schedule_id' => 'integer',
            'user_id' => 'integer',
            'notified_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ActivitySchedule, $this> */
    public function outing(): BelongsTo
    {
        return $this->belongsTo(ActivitySchedule::class, 'activity_schedule_id');
    }
}
