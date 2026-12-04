<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 行動予定表 (user, 2026-12-03): who goes out of the company on a day, why and when they come back — the office
 * whiteboard. One row per outing; a user may go out more than once a day. Additive only (a new table).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('scheduled_on');
            // 外出 (optional) and 戻り予定; 直帰 = not coming back that day
            $table->time('departs_at')->nullable();
            $table->time('returns_at')->nullable();
            $table->boolean('no_return')->default(false);
            $table->string('reason', 200);
            // 帰社: when the person came back
            $table->timestamp('returned_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('user_id');
            $table->index('created_by');
            $table->index('updated_by');
            // the board reads one day
            $table->index(['scheduled_on', 'departs_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_schedules');
    }
};
