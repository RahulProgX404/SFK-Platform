<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 行先掲示板 (user, 2026-12-03, second pass): an outing gets 戻り日付 (today by default; a trip may last days) and loses
 * 直帰 (no longer offered). Rows of before come back the day they went out (none was 直帰 when this was written).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_schedules', function (Blueprint $table): void {
            $table->date('returns_on')->nullable()->after('departs_at');
            $table->index('returns_on');
        });

        DB::table('activity_schedules')->whereNull('returns_on')->update(['returns_on' => DB::raw('scheduled_on')]);

        Schema::table('activity_schedules', function (Blueprint $table): void {
            $table->dropColumn('no_return');
        });
    }

    public function down(): void
    {
        Schema::table('activity_schedules', function (Blueprint $table): void {
            $table->boolean('no_return')->default(false);
        });

        Schema::table('activity_schedules', function (Blueprint $table): void {
            $table->dropIndex(['returns_on']);
            $table->dropColumn('returns_on');
        });
    }
};
