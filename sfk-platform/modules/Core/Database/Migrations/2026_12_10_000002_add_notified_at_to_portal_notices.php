<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The 通知 of a お知らせ went out (user, 2026-12-10; PortalNoticePublisher): at 掲載開始, once, to its 公開先. The notices
 * written so far have been on show already, so they count as told.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_notices', function (Blueprint $table): void {
            $table->timestamp('notified_at')->nullable();
        });
        DB::table('portal_notices')->where('published_at', '<=', now())->update(['notified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('portal_notices', function (Blueprint $table): void {
            $table->dropColumn('notified_at');
        });
    }
};
