<?php

declare(strict_types=1);

namespace Modules\Core\Application\Portal;

use Closure;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Support\Carbon;
use Modules\Core\Application\Cache\ReferenceCache;
use Modules\Core\Domain\Portal\PortalNoticeAudience;
use Modules\Core\Models\PortalNotice;

/**
 * The お知らせ section of /portal (user, 2026-12-08): the notices for the staff (公開先 社内 / 全員, user 2026-12-10) shown
 * now — 固定 first, then 重要, then the newest —
 * read through the reference cache (no query on a visit; a change of a notice bumps it, CoreServiceProvider), at most
 * LIMIT of them.
 */
final class PortalNotices
{
    public const LIMIT = 20;

    /** Days a notice counts as 新着 */
    public const NEW_DAYS = 7;

    /** @var (Closure(string): ?string)|null where administrators manage the notices (the settings panel registers it) */
    private static ?Closure $urls = null;

    /** @param  Closure(string): ?string  $urls  page ('index' | 'create') => its address */
    public static function manageUsing(Closure $urls): void
    {
        self::$urls = $urls;
    }

    public static function manageUrl(): ?string
    {
        return self::$urls === null ? null : (self::$urls)('index');
    }

    public static function createUrl(): ?string
    {
        return self::$urls === null ? null : (self::$urls)('create');
    }

    /**
     * @return list<array{id: int, title: string, html: string|null, important: bool, pinned: bool, date: string, new: bool}>
     */
    public static function visible(?Carbon $now = null): array
    {
        $now ??= now();
        $notices = ReferenceCache::rememberModels('portal-notices.staff', PortalNotice::class, fn () => PortalNotice::query()
            ->whereIn('audience', PortalNoticeAudience::staffValues())
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByDesc('is_pinned')
            ->orderByDesc('is_important')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(self::LIMIT * 2)
            ->get());

        $rows = [];
        foreach ($notices as $notice) {
            if (! $notice->isVisibleAt($now)) {
                continue;
            }
            $rows[] = [
                'id' => $notice->id,
                'title' => $notice->title,
                'html' => filled($notice->body) ? RichContentRenderer::make($notice->body)->toHtml() : null,
                'important' => $notice->is_important,
                'pinned' => $notice->is_pinned,
                'date' => $notice->published_at->format('Y/m/d'),
                'new' => $notice->published_at->greaterThan($now->copy()->subDays(self::NEW_DAYS)),
            ];
            if (count($rows) === self::LIMIT) {
                break;
            }
        }

        return $rows;
    }
}
