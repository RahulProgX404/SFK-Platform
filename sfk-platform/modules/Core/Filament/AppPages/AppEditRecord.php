<?php

declare(strict_types=1);

namespace Modules\Core\Filament\AppPages;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Core\Application\History\HasRecordHistory;
use Modules\Core\Application\History\RecordHistory;
use Modules\Core\Application\Records\RecordValidator;
use Modules\Core\Application\Records\RecordVersion;
use Modules\Core\Filament\AppPages\Concerns\HasAppChrome;
use Modules\Core\Filament\AppPages\Concerns\Records\RecordWatch;
use Modules\Core\Filament\Support\Done;

/**
 * Editing a record of an app (design_ref/add-invoice.png): ← and the app name at the top; キャンセル / 保存 in the footer
 * of the form, which stays at the bottom of the screen. A save that changed
 * the record adds a version to its 変更履歴 (subclasses with their own afterSave() call parent::afterSave()). The app's
 * RecordRules (AppResource::recordRules(): required fields, values that must differ or be unique) are checked on the form
 * with the record's other values, together with the inputs' own rules; an error of a field the form does not offer stops
 * the save with a message. A record someone else saved after the form was opened is not overwritten (RecordVersion).
 */
abstract class AppEditRecord extends EditRecord
{
    use HasAppChrome;
    use RecordWatch;

    /** 更新日時 of the record when the form was opened (RecordVersion) */
    #[Locked]
    public ?string $recordVersion = null;

    protected function afterFill(): void
    {
        $this->recordVersion = RecordVersion::of($this->record);
    }

    /** Optimistic locking: refuse to overwrite a version saved by someone else meanwhile. */
    protected function beforeSave(): void
    {
        if (! RecordVersion::unchanged($this->record, $this->recordVersion)) {
            Notification::make()->danger()->persistent()->title(RecordVersion::CONFLICT)->send();

            throw new Halt;
        }
    }

    public function appPageKind(): string
    {
        return 'edit';
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCancelFormAction()->label('キャンセル')->color('gray'),
            Action::make('saveRecord')->label('保存')->action(fn () => $this->save())->keyBindings(['mod+s']),
        ];
    }

    public function areFormActionsSticky(): bool
    {
        return true;
    }

    /**
     * The app's RecordRules, before the inputs are checked: when they find something, the errors of the inputs are added,
     * so the form shows every error of the save at once.
     */
    protected function beforeValidate(): void
    {
        $rules = $this->appResource()::recordRules();
        if ($rules === null) {
            return;
        }

        $form = (array) $this->data;
        [$errors, $elsewhere] = RecordValidator::split($rules, [...$rules->values($this->record), ...$form], $this->record, 'data', array_keys($form));
        if ($errors === [] && $elsewhere === []) {
            return;
        }

        try {
            $this->form->validate();
        } catch (ValidationException $exception) {
            $errors = array_merge_recursive($exception->errors(), $errors);
        }

        if ($elsewhere !== []) {
            Notification::make()->danger()->title(implode("\n", $elsewhere))->send();
        }
        if ($errors === []) {
            throw new Halt;
        }

        RecordValidator::throwIfAny(array_map(fn (array $messages): array => array_values(array_unique($messages)), $errors));
    }

    /**
     * The success toast (user 2026-12-16): which record was saved, that it is safe (saved, in 変更履歴, seen by everyone
     * who opens it) and the next step — 詳細を表示.
     */
    protected function getSavedNotification(): ?Notification
    {
        $resource = $this->appResource();
        $app = $resource::app();
        $history = $this->record instanceof HasRecordHistory && ($app === null || $app->record_history_enabled);
        $view = $resource::hasPage('view') && $resource::canView($this->record) ? $resource::getUrl('view', ['record' => $this->record]) : null;

        return Done::make(
            $resource::displayName().AppCreateRecord::quotedTitle($resource, $this->record).'を保存しました',
            '変更は保存され、ほかの人が開いても同じ内容が表示されます。'.($history ? '以前の内容は変更履歴から確認・復元できます。' : ''),
            $view !== null ? '詳細画面で内容を確認できます。' : null,
            $view !== null ? [Action::make('openRecord')->label('詳細を表示')->url($view)->button()] : [],
        );
    }

    protected function afterSave(): void
    {
        $this->recordVersion = RecordVersion::of($this->record);
        $app = $this->appResource()::app();

        if ($this->record instanceof HasRecordHistory && ($app === null || $app->record_history_enabled)) {
            $user = auth()->user();
            app(RecordHistory::class)->record($this->record, $user instanceof User ? $user->id : null);
        }
    }
}
