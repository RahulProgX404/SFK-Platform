<?php

declare(strict_types=1);

namespace Modules\Settings\Filament\Resources\Users\Pages;

use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Access\EmployeeDataAccess;
use Modules\Core\Application\Users\UserAccountService;
use Modules\Settings\Filament\Concerns\HasCommonChrome;
use Modules\Settings\Filament\Resources\Users\Actions\ResetPasswordAction;
use Modules\Settings\Filament\Resources\Users\Actions\UnlockLoginAction;
use Modules\Settings\Filament\Resources\Users\Pages\Concerns\HasUserFormPanes;
use Modules\Settings\Filament\Resources\Users\UserResource;

/**
 * Laid out like プロフィール (HasUserFormPanes): the 設定 menu of the form's parts, キャンセル / 変更を保存.
 *
 * @property User $record
 */
final class EditUser extends EditRecord
{
    use HasCommonChrome;
    use HasUserFormPanes;

    protected static string $resource = UserResource::class;

    public function getTitle(): string
    {
        return "{$this->record->name} さんの編集";
    }

    /** キャンセル on the left, 変更を保存 on the right (as プロフィール). */
    protected function getFormActions(): array
    {
        return [
            $this->getCancelFormAction()->label('キャンセル'),
            $this->getSaveFormAction()->label('変更を保存'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            UnlockLoginAction::make(),
            ViewAction::make(),
            ActionGroup::make([
                ResetPasswordAction::make(),
                DeleteAction::make()
                    ->visible(fn (User $record): bool => UserResource::canDelete($record))
                    ->using(function (User $record): bool {
                        app(UserAccountService::class)->delete($record, UserResource::actor());

                        return true;
                    }),
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['employee_category_ids'] = $this->record->employeeCategories()->pluck('employee_categories.id')->all();
        // the spaces the form offers (those of the dashboards the user opens) the user was added to by name; others are
        // kept on save, those of their 従業員カテゴリ follow the categories
        $data['space_ids'] = $this->record->spaces()
            ->wherePivot('direct', true)
            ->whereIn('spaces.panel_id', $this->record->grantedDashboards())
            ->pluck('spaces.id')
            ->all();

        // The rates are hidden from serialization; only administrators reach this page.
        foreach (EmployeeDataAccess::RATE_ATTRIBUTES as $attribute) {
            $data[$attribute] = $this->record->getAttribute($attribute);
        }

        return $data;
    }

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $record */
        $password = $data['password'] ?? null;
        unset($data['password']);

        return app(UserAccountService::class)->update($record, $data, $password, UserResource::actor())->user;
    }

    protected function getSavedNotification(): Notification
    {
        $notification = Notification::make()->success()->title('ユーザー情報を保存しました');

        return $notification;
    }

    protected function getRedirectUrl(): ?string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }

    public function commonPageKind(): string
    {
        return 'page';
    }
}
