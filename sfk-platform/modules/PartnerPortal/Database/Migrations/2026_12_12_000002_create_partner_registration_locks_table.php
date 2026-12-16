<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 新規登録 lock (user 2026-12-12, PP-14): wrong 確認 entries per 取引先; at the third in a row its 新規登録 is locked
 * until an administrator unlocks it on the 取引先's page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_registration_locks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->unique()->constrained('partners')->cascadeOnDelete();
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_registration_locks');
    }
};
