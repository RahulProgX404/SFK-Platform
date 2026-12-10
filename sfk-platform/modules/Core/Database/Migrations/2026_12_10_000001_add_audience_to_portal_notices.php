<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 公開先 of a お知らせ (user, 2026-12-10): 社内 (/portal), 取引先 (/partner/notices) or 全員. The notices written so far
 * were for the staff only, so they become 社内.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_notices', function (Blueprint $table): void {
            $table->string('audience', 16)->default('company');
        });
    }

    public function down(): void
    {
        Schema::table('portal_notices', function (Blueprint $table): void {
            $table->dropColumn('audience');
        });
    }
};
