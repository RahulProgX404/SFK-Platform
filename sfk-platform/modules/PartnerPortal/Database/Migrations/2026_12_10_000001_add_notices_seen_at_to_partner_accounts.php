<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When an account last opened お知らせ (user, 2026-12-10): a notice published or written since is 新着, and a sign-in with
 * 新着 opens /partner/notices instead of the home page (NoticeFeed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_accounts', function (Blueprint $table): void {
            $table->timestamp('notices_seen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('partner_accounts', function (Blueprint $table): void {
            $table->dropColumn('notices_seen_at');
        });
    }
};
