<?php

/*
 * Security audit 2026-12-17, SEC-002 (docs/security-review-2026-12-17.md): the staff side recorded no security event —
 * no failed or successful sign-in, password or rights change, permission change, deletion or export — and a deleted
 * record's 変更履歴 is deleted with it. Core SecurityLog writes one line per event to the channel `security`.
 */

use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Modules\Core\Access\UserType;
use Modules\Core\Application\Audit\SecurityLog;
use Modules\Core\Application\Auth\LoginLock;
use Modules\Core\Application\Export\ListCsvExport;
use Modules\Core\Application\Records\RecordDeletion;
use Modules\Core\Domain\Apps\AppAbility;
use Modules\MasterData\Models\Partner;

beforeEach(function () {
    $this->securityLog = storage_path('logs/security-test-'.getmypid().'-'.uniqid().'.log');
    config(['logging.channels.security' => ['driver' => 'single', 'path' => $this->securityLog, 'level' => 'info']]);
    Log::forgetChannel(SecurityLog::CHANNEL);
});

afterEach(function () {
    File::delete($this->securityLog);
    Log::forgetChannel(SecurityLog::CHANNEL);
});

/** @return list<array<string, mixed>> the logged events, in order */
function securityEvents(string $path): array
{
    if (! is_file($path)) {
        return [];
    }

    return array_values(array_filter(array_map(
        // the context, then the extra fields (the request's 参照番号)
        fn (string $line): ?array => preg_match('/(\{"event":.*?\})(?: \[\]| \{.*\})?\s*$/', $line, $json) === 1 ? json_decode($json[1], true) : null,
        file($path, FILE_IGNORE_NEW_LINES),
    )));
}

it('records wrong passwords, the lock, its release and a sign-in — never the password or the e-mail address', function () {
    $user = User::factory()->create(['password' => 'Login-1234', 'email' => 'log.user@example.test']);
    $login = ['login' => 'log.user'];

    $this->post('/login', [...$login, 'password' => 'Wrong-secret-1']);
    $this->post('/login', ['login' => 'nobody.here', 'password' => 'Wrong-secret-2']);
    $this->post('/login', [...$login, 'password' => 'Wrong-secret-3']);
    $this->post('/login', [...$login, 'password' => 'Wrong-secret-4']);
    LoginLock::unlock($user->fresh());
    $this->post('/login', [...$login, 'password' => 'Login-1234'])->assertRedirect();

    $events = array_values(array_filter(securityEvents($this->securityLog), fn (array $event): bool => str_starts_with($event['event'], 'auth.')));
    expect(array_column($events, 'event'))->toBe([
        SecurityLog::LOGIN_FAILED, SecurityLog::LOGIN_FAILED, SecurityLog::LOGIN_FAILED, SecurityLog::LOGIN_FAILED,
        SecurityLog::LOCKED, SecurityLog::UNLOCKED, SecurityLog::LOGIN,
    ])
        ->and($events[0])->toMatchArray(['account' => 'users', 'account_id' => $user->id, 'in_a_row' => 1, 'ip' => '127.0.0.1'])
        ->and($events[1])->toMatchArray(['account_id' => null, 'reason' => 'unknown_login_id'])
        ->and($events[6])->toMatchArray(['guard' => 'web', 'account_id' => $user->id]);

    $raw = (string) file_get_contents($this->securityLog);
    expect($raw)->not->toContain('Wrong-secret')->not->toContain('Login-1234')->not->toContain('log.user@example.test');
});

it('records failed スーパー管理者 logins', function () {
    User::factory()->superAdmin()->create(['email' => 'root@example.test', 'password' => 'Root-1234']);

    $this->post('/login/admin', ['email' => 'root@example.test', 'password' => 'Not-it-99']);

    expect(collect(securityEvents($this->securityLog))->firstWhere('event', SecurityLog::LOGIN_FAILED) ?? [])->toMatchArray(['event' => SecurityLog::LOGIN_FAILED, 'reason' => 'super_admin_login']);
});

it('records password and rights changes, app permission changes, deletions and exports, with who did them', function () {
    $admin = User::factory()->admin()->create();
    $employee = User::factory()->create();
    $this->actingAs($admin);

    $employee->forceFill(['password' => 'Changed-5678'])->save();
    $employee->forceFill(['user_type' => UserType::Admin, 'show_financial_analysis' => true])->save();
    $app = openAppTo('partner-master', $employee);
    $app->permissions()->firstOrFail()->update([AppAbility::Create->column() => true]);
    $partner = Partner::query()->create(['name' => '削除商事', 'short_name' => '削除', 'is_customer' => true, 'code' => 'C990']);
    expect(app(RecordDeletion::class)->delete($partner))->toBeNull();
    app(ListCsvExport::class)->download(Partner::query(), ['name' => '取引先名'], '取引先');

    $events = collect(securityEvents($this->securityLog))->keyBy('event');
    expect($events[SecurityLog::PASSWORD_CHANGED] ?? null)->toMatchArray(['user_id' => $employee->id, 'actor_id' => $admin->id])
        ->and($events[SecurityLog::RIGHTS_CHANGED] ?? null)->toMatchArray(['user_id' => $employee->id, 'fields' => ['user_type', 'show_financial_analysis'], 'user_type' => 'admin'])
        ->and($events[SecurityLog::PERMISSION_CHANGED] ?? null)->toMatchArray(['table' => 'app_permissions', 'change' => 'updated', 'actor_id' => $admin->id])
        ->and($events[SecurityLog::RECORD_DELETED] ?? null)->toMatchArray(['table' => 'partners', 'id' => $partner->id, 'actor_id' => $admin->id])
        ->and($events[SecurityLog::EXPORTED] ?? null)->toMatchArray(['kind' => 'csv', 'table' => 'partners', 'columns' => 1]);
    expect((string) file_get_contents($this->securityLog))->not->toContain('Changed-5678');
});

it('never stops the work it records when the log cannot be written', function () {
    config(['logging.channels.security' => ['driver' => 'single', 'path' => '/proc/no-such-dir/security.log']]);
    Log::forgetChannel(SecurityLog::CHANNEL);
    $partner = Partner::query()->create(['name' => '継続商事', 'short_name' => '継続', 'is_customer' => true, 'code' => 'C991']);

    expect(app(RecordDeletion::class)->delete($partner))->toBeNull()
        ->and(Partner::query()->whereKey($partner->id)->exists())->toBeFalse();
});
