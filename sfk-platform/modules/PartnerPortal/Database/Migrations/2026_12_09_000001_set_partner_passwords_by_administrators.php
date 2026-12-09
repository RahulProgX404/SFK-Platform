<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 取引先ポータル accounts as the staff's (user, 2026-12-09): an administrator sets the first password on the 取引先's
 * page and the person must replace it at the first sign-in (`must_change_password`); 3 wrong passwords in a row lock the
 * account (`failed_login_attempts`, `locked_at`, Core LoginLock) until an administrator unlocks it. Invitations and the
 * e-mailed reset links are gone, with their token table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_accounts', function (Blueprint $table): void {
            $table->boolean('must_change_password')->default(true);
            $table->unsignedSmallInteger('failed_login_attempts')->default(0);
            $table->timestamp('locked_at')->nullable();
        });
        Schema::table('partner_accounts', function (Blueprint $table): void {
            $table->dropColumn('invited_at');
        });
        Schema::dropIfExists('partner_password_reset_tokens');
    }

    public function down(): void
    {
        Schema::create('partner_password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        Schema::table('partner_accounts', function (Blueprint $table): void {
            $table->timestamp('invited_at')->nullable();
        });
        Schema::table('partner_accounts', function (Blueprint $table): void {
            $table->dropColumn(['must_change_password', 'failed_login_attempts', 'locked_at']);
        });
    }
};
