<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 宛先 of a 取引先's message (user 2026-12-15, PP-05): one of the 取引先's 自社担当者 (`partner_staff`), or null for all of
 * them (and for every message before). The person keeps the message when they leave the 担当: only a deleted user
 * clears it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_messages', function (Blueprint $table): void {
            $table->foreignId('to_user_id')->nullable()->after('user_id')->index()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('partner_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('to_user_id');
        });
    }
};
