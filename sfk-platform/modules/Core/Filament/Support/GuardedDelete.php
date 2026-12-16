<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Support;

use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Modules\Core\Application\Records\RecordDeletion;

/**
 * 削除する of a record that other records still use is refused with what uses it (RecordDeletion), instead of a
 * database error. Its own parts are deleted with it; the confirmation warns of the other apps' records it affects
 * (DeleteImpact).
 */
final class GuardedDelete
{
    public static function apply(DeleteAction $action): DeleteAction
    {
        return $action
            ->modalDescription(fn (Model $record): HtmlString => DeleteImpact::description($record, [$record->getKey()]))
            ->modalCancelActionLabel(fn (Model $record): string => DeleteImpact::cancelLabel($record))
            ->before(function (DeleteAction $action, Model $record): void {
                $reason = app(RecordDeletion::class)->blocker($record);
                if ($reason !== null) {
                    // what failed, why (the records using it) and what to do — the record is unchanged
                    Notification::make()->danger()->title('削除できません')
                        ->body(e($reason).'<br>'.e('レコードはそのまま残っています。使っているレコードの参照を外してから、もう一度削除してください。'))
                        ->persistent()->send();
                    $action->cancel();
                }
            })
            // the success toast (user 2026-12-16): done, safe, what happens next
            ->successNotification(fn (): Notification => Done::make(
                '削除しました',
                '削除は完了し、一覧から取り除きました。',
                '関連する集計（売掛・買掛・原価など）は、残ったレコードから計算し直されます。',
            ));
    }
}
