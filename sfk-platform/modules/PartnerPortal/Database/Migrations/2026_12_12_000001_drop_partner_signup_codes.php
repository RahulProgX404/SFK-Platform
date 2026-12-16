<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 初回ログインコード removed (user 2026-12-12, PP-14): a 取引先 registers itself only with a recent 請求書, so the issued
 * codes (hashes only) go.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('partner_signup_codes');
    }

    public function down(): void
    {
        Schema::create('partner_signup_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->index()->constrained('partners')->cascadeOnDelete();
            $table->string('code_hash', 64);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('used_by_account_id')->nullable()->index()->constrained('partner_accounts')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }
};
