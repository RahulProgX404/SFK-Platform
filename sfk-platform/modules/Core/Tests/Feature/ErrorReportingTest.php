<?php

/*
 * No error is silently ignored (AGENTS.md): a fallback that keeps a page working still reports what failed, so it
 * reaches the error log.
 */

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Application\Audit\SecurityLog;
use Modules\Core\Application\Cache\CacheVersions;

it('keeps working when the security log cannot be written, and reports why', function () {
    Exceptions::fake();
    // a log file that cannot be opened (nobody may write into /proc)
    config(['logging.channels.'.SecurityLog::CHANNEL.'.handler_with.stream' => '/proc/sfk-no-log/security.log']);
    Log::forgetChannel(SecurityLog::CHANNEL);

    SecurityLog::record('login.failed', ['email' => 'shiken@example.test']);

    Exceptions::assertReported(UnexpectedValueException::class);
});

it('answers without cache versions when their table cannot be read, and reports why', function () {
    Exceptions::fake();
    Schema::drop('cache_versions');

    expect(CacheVersions::get('reference'))->toBe('-');
    Exceptions::assertReported(QueryException::class);
});
