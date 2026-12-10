<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 既読 of the お知らせ per account (user, 2026-12-10): a notice is 未読 until the account opens it — the お知らせ tab
 * shows how many, and a sign-in with one opens お知らせ (NoticeFeed). A row names either a notice of the portal or one
 * of 共通管理 → お知らせ (公開先 取引先 / 全員), and goes with it. It replaces `notices_seen_at` (one mark for all).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_notice_reads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_account_id')->index()->constrained('partner_accounts')->cascadeOnDelete();
            $table->foreignId('partner_notice_id')->nullable()->index()->constrained('partner_notices')->cascadeOnDelete();
            $table->foreignId('portal_notice_id')->nullable()->index()->constrained('portal_notices')->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->unique(['partner_account_id', 'partner_notice_id']);
            $table->unique(['partner_account_id', 'portal_notice_id']);
        });

        Schema::table('partner_accounts', function (Blueprint $table): void {
            $table->dropColumn('notices_seen_at');
        });
    }

    public function down(): void
    {
        Schema::table('partner_accounts', function (Blueprint $table): void {
            $table->timestamp('notices_seen_at')->nullable();
        });
        Schema::dropIfExists('partner_notice_reads');
    }
};
