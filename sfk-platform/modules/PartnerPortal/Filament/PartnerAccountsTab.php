<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Filament;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Core\Filament\Records\RecordActions;
use Modules\Core\Filament\Records\RecordTabs;
use Modules\Core\Filament\Support\Done;
use Modules\MasterData\Filament\Resources\Partners\Pages\ViewPartner;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Application\PartnerAccounts;
use Modules\PartnerPortal\Application\PartnerRegistration;
use Modules\PartnerPortal\Models\PartnerAccount;

/**
 * 取引先ポータル on a 01. 取引先マスタ record (user, 2026-12-09): the tab 取引先ポータル lists the 取引先's accounts with their
 * state (利用中 / 初回ログイン待ち / ロック中 / 停止中) and is where administrators manage them, as ユーザー管理 for the
 * staff — アカウントを追加 with a first password (typed, or generated and shown once), 編集, パスワード再設定, ロック解除,
 * 利用停止 / 再開 and 削除 (初回ログインコードを発行 was removed 2026-12-12, user) — and 新規登録のロックを解除 when three wrong
 * 確認 entries locked the 取引先's 新規登録 (PP-14, user 2026-12-12). Only administrators (ユーザー種別) see the tab, only for 得意先 / 仕入先.
 */
final class PartnerAccountsTab
{
    public const KEY = 'partner-portal';

    public static function register(RecordTabs $tabs, RecordActions $actions): void
    {
        $tabs->tab(
            ViewPartner::TABS,
            self::KEY,
            '取引先ポータル',
            'heroicon-o-globe-alt',
            900,
            fn (Model $partner): bool => self::mayManage() && $partner instanceof Partner && ($partner->is_customer || $partner->is_supplier),
            fn (Model $partner): array => [
                'view' => 'partner-portal::partner.accounts',
                'viewData' => [
                    'accounts' => PartnerAccount::query()->where('partner_id', $partner->getKey())->orderBy('name')->get(),
                    'loginUrl' => route('partner.login'),
                    'signupLocked' => $partner instanceof Partner && app(PartnerRegistration::class)->isLocked($partner),
                ],
            ],
        );

        $actions->add(ViewPartner::TABS, fn (): array => [
            self::create(),
            self::edit(),
            self::resetPassword(),
            self::unlock(),
            self::unlockSignup(),
            self::toggle(),
            self::delete(),
        ]);
    }

    private static function create(): Action
    {
        return self::base('partnerPortalCreate')
            ->label('アカウントを追加')
            ->icon(Heroicon::OutlinedUserPlus)
            ->modalHeading('取引先ポータルのアカウントを追加')
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel('追加する')
            ->schema([
                ...self::fields(),
                self::passwordField('初期パスワード'),
            ])
            ->fillForm(['can_view_billing' => true])
            ->action(function (array $data, Partner $record, Action $action): void {
                $result = self::attempt($action, fn (): array => app(PartnerAccounts::class)->create(self::viewer(), [...$data, 'partner_id' => $record->getKey()]));
                self::credentials('アカウントを追加しました', $result['password'])->send();
            });
    }

    private static function edit(): Action
    {
        return self::base('partnerPortalEdit')
            ->label('編集')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->modalHeading('アカウントを編集')
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel('保存')
            ->schema(self::fields())
            ->fillForm(fn (Partner $record, array $arguments): array => self::account($record, $arguments)->only(['name', 'email', 'can_view_billing']))
            ->action(function (array $data, Partner $record, array $arguments, Action $action): void {
                self::attempt($action, fn (): PartnerAccount => app(PartnerAccounts::class)->update(self::viewer(), self::account($record, $arguments), $data));
                Done::make('保存しました', '保存が完了しました。')->send();
            });
    }

    private static function resetPassword(): Action
    {
        return self::base('partnerPortalResetPassword')
            ->label('パスワード再設定')
            ->icon(Heroicon::OutlinedKey)
            ->modalHeading(fn (Partner $record, array $arguments): string => self::account($record, $arguments)->name.' 様のパスワード再設定')
            ->modalSubmitActionLabel('再設定する')
            ->schema([self::passwordField('新しいパスワード')])
            ->action(function (array $data, Partner $record, array $arguments, Action $action): void {
                $password = self::attempt($action, fn (): ?string => app(PartnerAccounts::class)->resetPassword(self::viewer(), self::account($record, $arguments), $data['password'] ?? null));
                self::credentials('パスワードを再設定しました', $password)->send();
            });
    }

    private static function unlock(): Action
    {
        return self::base('partnerPortalUnlock')
            ->label('ロック解除')
            ->icon(Heroicon::OutlinedLockOpen)
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedLockOpen)
            ->modalHeading(fn (Partner $record, array $arguments): string => self::account($record, $arguments)->name.' 様のロックを解除しますか？')
            ->modalSubmitActionLabel('解除する')
            ->action(function (Partner $record, array $arguments): void {
                app(PartnerAccounts::class)->unlock(self::viewer(), self::account($record, $arguments));
                Done::make('ロックを解除しました', 'このアカウントは、すぐにログインできます。', '必要なら、本人にパスワードの確認を伝えてください。')->send();
            });
    }

    /** 新規登録のロックを解除 (PP-14): the 取引先 may try its 請求書 again (three wrong entries in a row lock it again). */
    private static function unlockSignup(): Action
    {
        return self::base('partnerPortalUnlockSignup')
            ->label('新規登録のロックを解除')
            ->icon(Heroicon::OutlinedLockOpen)
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedLockOpen)
            ->modalHeading('新規登録のロックを解除しますか？')
            ->modalSubmitActionLabel('解除する')
            ->action(function (Partner $record): void {
                app(PartnerRegistration::class)->unlock(self::viewer(), $record);
                Done::make('新規登録のロックを解除しました', 'この取引先は、もう一度ポータルの新規登録ができます。')->send();
            });
    }

    private static function toggle(): Action
    {
        return self::base('partnerPortalToggle')
            ->label(fn (Partner $record, array $arguments): string => self::account($record, $arguments)->is_active ? '利用停止' : '再開')
            ->requiresConfirmation()
            ->modalHeading(fn (Partner $record, array $arguments): string => self::account($record, $arguments)->is_active ? 'このアカウントを利用停止にしますか？' : 'このアカウントを再開しますか？')
            ->modalSubmitActionLabel(fn (Partner $record, array $arguments): string => self::account($record, $arguments)->is_active ? '停止する' : '再開する')
            ->action(function (Partner $record, array $arguments): void {
                $account = self::account($record, $arguments);
                app(PartnerAccounts::class)->setActive(self::viewer(), $account, ! $account->is_active);
                Notification::make()->success()->title($account->is_active ? '再開しました' : '利用停止にしました')->send();
            });
    }

    private static function delete(): Action
    {
        return self::base('partnerPortalDelete')
            ->label('削除')
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalIconColor('danger')
            ->modalHeading('このアカウントを削除しますか？')
            ->modalSubmitActionLabel('削除する')
            ->modalSubmitAction(fn (Action $action): Action => $action->color('danger'))
            ->action(function (Partner $record, array $arguments): void {
                app(PartnerAccounts::class)->delete(self::viewer(), self::account($record, $arguments));
                Done::make('削除しました', '削除が完了しました。')->send();
            });
    }

    private static function base(string $name): Action
    {
        return Action::make($name)
            ->visible(fn (): bool => self::mayManage())
            ->modalCancelActionLabel('キャンセル');
    }

    /** @return list<TextInput|Toggle> */
    private static function fields(): array
    {
        return [
            TextInput::make('name')->label('氏名')->required()->maxLength(64),
            TextInput::make('email')->label('メールアドレス（ログインID）')->email()->required()->maxLength(191),
            Toggle::make('can_view_billing')->label('請求・支払情報を表示'),
        ];
    }

    private static function passwordField(string $label): TextInput
    {
        return TextInput::make('password')
            ->label($label)
            ->password()
            ->revealable()
            ->autocomplete('new-password')
            ->placeholder('空欄の場合は自動生成')
            ->rule(PartnerAccounts::passwordRule());
    }

    /** The generated password is shown once, until closed (as ユーザー管理). */
    private static function credentials(string $title, ?string $generated): Notification
    {
        $notification = Notification::make()->success()->title($title);

        return $generated === null ? $notification : $notification->persistent()->body('仮パスワード：<strong>'.e($generated).'</strong>');
    }

    /**
     * Runs a change; a refused one shows its first message and keeps the dialog open.
     *
     * @template T
     *
     * @param  \Closure(): T  $change
     * @return T
     */
    private static function attempt(Action $action, \Closure $change): mixed
    {
        try {
            return $change();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title((string) collect($exception->errors())->flatten()->first())->send();
            $action->halt();

            throw $exception;
        }
    }

    /**
     * The account of this 取引先 the row names (another 取引先's account = 404).
     *
     * @param  array<string, mixed>  $arguments
     */
    private static function account(Partner $partner, array $arguments): PartnerAccount
    {
        return PartnerAccount::query()->where('partner_id', $partner->getKey())->findOrFail((int) ($arguments['account'] ?? 0));
    }

    private static function viewer(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private static function mayManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && PartnerAccounts::mayManage($user);
    }
}
