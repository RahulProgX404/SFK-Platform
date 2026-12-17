<?php

declare(strict_types=1);

namespace Modules\Production\Application\DailyReports;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Core\Access\AppAccess;
use Modules\Production\Models\DailyReport;

/**
 * 作業者 of a 日報 (user 2026-12-17, security audit SEC-003): a user files reports only for themselves — the hours of a
 * 日報 are its 作業者's 勤務時間 and 収入. Who may name anyone: the app's administrators (AppAccess::manages: 管理者 and
 * アプリ管理 of 08. 日報入力) and users with 財務分析を表示 (they see everyone's reports). Work without a signed-in user
 * (imports, commands) is not limited.
 *
 * Checked on every save (ProductionServiceProvider: DailyReport::saving → guard()), whatever screen sent it; the quick
 * entry and the edit page only offer the user themselves.
 */
final class WorkerChoice
{
    public const APP_CODE = 'daily-report';

    public const NOT_ALLOWED = '作業者には自分だけを選択できます。';

    /** Whether the user may name anyone as 作業者 (else only themselves). */
    public static function choosesAnyone(?User $user): bool
    {
        return $user === null || AppAccess::manages($user, self::APP_CODE) || $user->seesFinancialAnalysis();
    }

    /** The 作業者 the user may name: null = anyone, else only this user id. */
    public static function onlyFor(?User $user): ?int
    {
        return self::choosesAnyone($user) ? null : $user?->id;
    }

    /** A report saved by a user who may name only themselves, for someone else (a new one, or its 作業者 changed): refused. */
    public static function guard(DailyReport $report): void
    {
        $user = auth('web')->user();
        if (! $user instanceof User || self::choosesAnyone($user)) {
            return;
        }
        if (($report->exists && ! $report->isDirty('user_id')) || (int) $report->user_id === $user->id) {
            return;
        }

        throw ValidationException::withMessages(['user_id' => self::NOT_ALLOWED]);
    }
}
