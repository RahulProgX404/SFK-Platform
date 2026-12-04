<?php

declare(strict_types=1);

namespace Modules\HumanResources\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 外出予定 of the 行先掲示板 (user 2026-12-03): one outing of a person — the day they go out (always the day it is
 * entered), 外出時刻, 戻り日付 + 戻り予定, the reason and 帰社 once they are back. Everyone sees the board; who changes
 * an outing: Application\ActivitySchedules\ActivityBoard::canChange().
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $scheduled_on
 * @property string|null $departs_at
 * @property CarbonImmutable|null $returns_on
 * @property string|null $returns_at
 * @property string $reason
 * @property CarbonImmutable|null $returned_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read User $user
 */
final class ActivitySchedule extends Model
{
    protected $table = 'activity_schedules';

    protected $fillable = ['user_id', 'scheduled_on', 'departs_at', 'returns_on', 'returns_at', 'reason', 'returned_at', 'created_by', 'updated_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'scheduled_on' => 'immutable_date',
            'returns_on' => 'immutable_date',
            'returned_at' => 'immutable_datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** 戻り日付: the day they come back (the day they went out when none was given). */
    public function comesBackOn(): CarbonImmutable
    {
        return $this->returns_on ?? $this->scheduled_on;
    }

    /** 外出 / 戻り予定 as HH:MM (the database may answer HH:MM:SS). */
    public static function hm(?string $time): ?string
    {
        return $time === null || $time === '' ? null : substr($time, 0, 5);
    }
}
