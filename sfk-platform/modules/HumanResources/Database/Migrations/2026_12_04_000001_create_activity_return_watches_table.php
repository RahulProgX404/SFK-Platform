<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 行先掲示板 帰社通知 (user, 2026-12-04): a user who pressed 通知 on someone's row while they are out is told when that
 * person comes back (帰社). One row per outing and user — the button is pressed once per row. Additive only (a new table).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_return_watches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_schedule_id')->constrained('activity_schedules')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // when the 帰社 通知 went out (null = waiting)
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->unique(['activity_schedule_id', 'user_id']);
            $table->index('activity_schedule_id');
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_return_watches');
    }
};
