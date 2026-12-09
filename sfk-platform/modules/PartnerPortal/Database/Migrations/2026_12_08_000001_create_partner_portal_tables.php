<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 取引先ポータル (docs/partner-portal.md): the sign-in accounts of customers' and suppliers' people (own table and guard
 * — never in `users`, so no list of staff ever shows them and they can never open a dashboard), the one message chat
 * of each 取引先 with the company, the portal's お知らせ, its 通知 and the access log (sign-ins, downloads).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->index()->constrained('partners')->cascadeOnDelete();
            $table->string('name', 64);
            $table->string('email', 191)->unique();
            // null until the person sets it from the invitation
            $table->string('password')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('can_view_billing')->default(true);
            $table->boolean('email_notifications')->default(true);
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('password_set_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('partner_password_reset_tokens', function (Blueprint $table): void {
            $table->string('email', 191)->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('partner_threads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->unique()->constrained('partners')->cascadeOnDelete();
            $table->timestamp('last_message_at')->nullable()->index();
            // partner | staff: who wrote last — a thread whose last message is the partner's waits for a reply
            $table->string('last_sender', 8)->nullable();
            $table->timestamp('partner_read_at')->nullable();
            $table->timestamp('staff_read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('partner_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_thread_id')->index()->constrained('partner_threads')->cascadeOnDelete();
            $table->foreignId('partner_account_id')->nullable()->index()->constrained('partner_accounts')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->text('body')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->unsignedBigInteger('attachment_size')->nullable();
            $table->string('attachment_mime', 128)->nullable();
            $table->timestamps();
        });

        Schema::create('partner_notices', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 120);
            $table->text('body')->nullable();
            $table->string('audience', 16)->default('all');
            $table->foreignId('partner_id')->nullable()->index()->constrained('partners')->cascadeOnDelete();
            $table->boolean('is_important')->default(false);
            $table->timestamp('published_at')->index();
            $table->timestamp('expires_at')->nullable();
            // the 通知 of the notice went out (at publication; NoticePublisher)
            $table->timestamp('notified_at')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('partner_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_account_id')->constrained('partner_accounts')->cascadeOnDelete();
            $table->string('kind', 32);
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->string('url', 500)->nullable();
            $table->string('once_key', 120)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['partner_account_id', 'read_at']);
            $table->unique(['partner_account_id', 'once_key']);
        });

        Schema::create('partner_access_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->index()->constrained('partners')->cascadeOnDelete();
            $table->foreignId('partner_account_id')->nullable()->index()->constrained('partner_accounts')->nullOnDelete();
            $table->string('action', 32);
            $table->string('subject', 160)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_access_logs');
        Schema::dropIfExists('partner_notifications');
        Schema::dropIfExists('partner_notices');
        Schema::dropIfExists('partner_messages');
        Schema::dropIfExists('partner_threads');
        Schema::dropIfExists('partner_password_reset_tokens');
        Schema::dropIfExists('partner_accounts');
    }
};
