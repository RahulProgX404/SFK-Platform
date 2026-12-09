<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * お知らせ of /portal (user, 2026-12-08: the portal shows the greeting and ONE notice section, where administrators add
 * important notices): a list of notices, each with 重要, 掲載開始 and 掲載終了. The one rich text per dashboard the portal
 * showed before (dashboard_portals.notice) becomes the first notice, so nothing written there is lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_notices', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 120);
            $table->text('body')->nullable();
            $table->boolean('is_important')->default(false);
            $table->boolean('is_pinned')->default(false);
            $table->timestamp('published_at')->index();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        if (Schema::hasTable('dashboard_portals')) {
            $rows = DB::table('dashboard_portals')->whereNotNull('notice')->where('notice', '<>', '')->orderBy('id')->get(['notice', 'updated_at']);
            foreach ($rows as $row) {
                $when = $row->updated_at ?? now();
                DB::table('portal_notices')->insert([
                    'title' => 'お知らせ',
                    'body' => $row->notice,
                    'is_important' => false,
                    'is_pinned' => false,
                    'published_at' => $when,
                    'created_at' => $when,
                    'updated_at' => $when,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_notices');
    }
};
