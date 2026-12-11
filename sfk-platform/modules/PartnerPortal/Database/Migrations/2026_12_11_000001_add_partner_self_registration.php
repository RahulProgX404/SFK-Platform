<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * はじめてご利用の方 (user 2026-12-11, rule PP-14): a 取引先 registers its own account — proved by a recent 請求書 (得意先),
 * a recent payment of the company (仕入先) or a 初回ログインコード an administrator issued (new 取引先) — and confirms its
 * e-mail address with a 6-digit 確認番号. The codes are kept as hashes only.
 */
return new class extends Migration
{
    public function up(): void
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

        Schema::table('partner_accounts', function (Blueprint $table): void {
            $table->string('registered_via', 16)->nullable();
            $table->string('registration_proof', 120)->nullable();
            $table->timestamp('email_verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('partner_accounts', function (Blueprint $table): void {
            $table->dropColumn(['registered_via', 'registration_proof', 'email_verified_at']);
        });
        Schema::dropIfExists('partner_signup_codes');
    }
};
