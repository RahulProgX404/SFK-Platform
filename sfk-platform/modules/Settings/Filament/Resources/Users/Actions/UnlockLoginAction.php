<?php

declare(strict_types=1);

namespace Modules\Settings\Filament\Resources\Users\Actions;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Modules\Core\Application\Auth\LoginLock;
use Modules\Core\Filament\Support\Done;
use Modules\Settings\Filament\Resources\Users\UserResource;

/**
 * ロック解除 (user, 2026-12-09): an account locked after 3 wrong passwords in a row (Core LoginLock) signs in again when
 * the lock runs out (15 minutes, user 2026-12-17) or sooner, once an administrator who may change the user unlocks it here.
 */
final class UnlockLoginAction
{
    public static function make(): Action
    {
        return Action::make('unlockLogin')
            ->label('ロック解除')
            ->icon(Heroicon::OutlinedLockOpen)
            ->color('danger')
            ->visible(fn (User $record): bool => LoginLock::isLocked($record) && UserResource::canEdit($record))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedLockOpen)
            ->modalHeading(fn (User $record): string => "{$record->name} さんのロックを解除しますか？")
            ->modalSubmitActionLabel('解除する')
            ->modalCancelActionLabel('キャンセル')
            ->action(function (User $record): void {
                abort_unless(UserResource::canEdit($record), 403);
                LoginLock::unlock($record);
                Done::make('ロックを解除しました', 'このアカウントは、すぐにログインできます。', '必要なら、本人にパスワードの確認を伝えてください。')->send();
            });
    }
}
