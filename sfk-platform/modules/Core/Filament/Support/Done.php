<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Support;

use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * The success toast of every screen (user 2026-12-16, the 10 states): it confirms what was done (naming the record),
 * reassures (what is safe now — saved, recorded in 変更履歴, sent to whom) and shows what happens next, with the next
 * step as a button where there is one. Toasts keep their own design (only the texts and buttons are set here).
 */
final class Done
{
    /**
     * @param  string  $title  what was done, e.g. 「受注 sfk-0000123 を登録しました」
     * @param  string|null  $assure  why the user can rest, e.g. 「保存が完了し、変更履歴に記録しました。」
     * @param  string|null  $next  what happens / what to do next, e.g. 「売上入力ボタンから売上を登録できます。」
     * @param  list<Action>  $actions  the next steps as buttons
     */
    public static function make(string $title, ?string $assure = null, ?string $next = null, array $actions = []): Notification
    {
        $lines = array_values(array_filter([$assure, $next !== null ? '次へ: '.$next : null]));

        return Notification::make()
            ->success()
            ->title($title)
            ->body($lines === [] ? null : implode('<br>', array_map('e', $lines))) // escaped; Filament sanitizes the body as HTML
            ->actions($actions);
    }
}
