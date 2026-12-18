<?php

declare(strict_types=1);

namespace Modules\Core\Application\Audit;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * セキュリティログ (security audit 2026-12-17, SEC-002, docs/security-review-2026-12-17.md): one line per event that
 * matters for security — sign-ins, wrong passwords, locks, password and rights changes, app permission changes,
 * deletions and exports — on the log channel `security` (stderr by default, so Render / AWS keep it with the app's
 * logs; `LOG_SECURITY_STREAM` sends it elsewhere). Before, the staff side left no trace of these: a deleted record's
 * 変更履歴 is deleted with it.
 *
 * Only ids, names of fields, counts and the address — never a password, token, e-mail address or field value. Never
 * fails the request it records.
 */
final class SecurityLog
{
    public const CHANNEL = 'security';

    public const LOGIN = 'auth.login';

    public const LOGOUT = 'auth.logout';

    public const LOGIN_FAILED = 'auth.failed';

    public const LOCKED = 'auth.locked';

    public const UNLOCKED = 'auth.unlocked';

    public const PASSWORD_CHANGED = 'user.password_changed';

    public const USER_CREATED = 'user.created';

    public const USER_DELETED = 'user.deleted';

    public const RIGHTS_CHANGED = 'user.rights_changed';

    public const PERMISSION_CHANGED = 'app.permission_changed';

    public const RECORD_DELETED = 'record.deleted';

    public const EXPORTED = 'data.exported';

    /** @param  array<string, scalar|list<scalar>|null>  $context */
    public static function record(string $event, array $context = []): void
    {
        try {
            $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
            Log::channel(self::CHANNEL)->info($event, [
                'event' => $event,
                'actor_id' => auth('web')->id(),
                'ip' => $request?->ip(),
                ...$context,
            ]);
        } catch (Throwable $exception) {
            // a log that cannot be written never stops the work it records; the default log still gets it
            report($exception);
        }
    }
}
