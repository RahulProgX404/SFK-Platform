<?php

declare(strict_types=1);

namespace Modules\Core\Filament\AppPages\Concerns\Lists;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Cancel;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Modules\Core\Application\Records\RecordDeletion;
use Modules\Core\Filament\Support\DeleteImpact;
use Modules\Core\Filament\Support\Done;

/**
 * 「…」 → 一括削除 / 選択したレコードを削除 of an app list: asked twice (what goes with the records, then that it
 * cannot be undone), deleted one by one in one transaction (RecordDeletion); records still used are kept.
 *
 * Part of Modules\Core\Filament\AppPages\AppListRecords (the shared app list); uses its views, fields and access rights.
 */
trait BulkDeletion
{
    /** @var array<string, int> skippableCount() per target, for the one request that draws the confirmation */
    protected array $skippableCounts = [];

    /** 一括削除: on in その他の設定, for administrators who may delete the app's records. */
    public function canBulkDelete(): bool
    {
        return $this->appSetting('bulk_delete_enabled') && $this->isAppAdministrator() && $this->appResource()::canDeleteAny();
    }

    /**
     * 「…」 → 一括削除 / 選択したレコードを削除 (red): with no row checked it deletes every record of the list as
     * filtered and searched (一括削除: on in その他の設定, administrators), with rows checked only those (users with
     * 削除). It asks twice — how many and what goes with them, then that it cannot be undone (confirmBulkDelete).
     */
    private function bulkDeleteAction(): Action
    {
        return Action::make('bulkDelete')
            // the label follows the checked rows ($store.sfkCheckedRows)
            ->label(new HtmlString('<span x-show="$store.sfkCheckedRows === 0">一括削除</span><span x-show="$store.sfkCheckedRows > 0" x-cloak>選択したレコードを削除</span>'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (): bool => $this->appResource()::canDeleteAny())
            // without 一括削除 the item is there for checked rows only
            ->extraAttributes(fn (): array => $this->canBulkDelete() ? [] : ['x-show' => '$store.sfkCheckedRows > 0'])
            // mounted through the table, so the checked rows come along
            ->accessSelectedRecords()
            ->alpineClickHandler("(t => t ? Alpine.\$data(t).mountAction('bulkDelete') : \$wire.mountAction('bulkDelete'))(\$wire.\$el.querySelector('[x-data^=filamentTable]'))")
            ->mountUsing(function (Action $action): void {
                if ($action->getSelectedRecords()->isNotEmpty()) {
                    return;
                }
                if (! $this->canBulkDelete()) {
                    Notification::make()->warning()->title('レコードを選択してください。')->send();

                    throw new Cancel;
                }
                if (($this->getFilteredTableQuery()?->count() ?? 0) === 0) {
                    Notification::make()->warning()->title('削除するレコードがありません。')->send();

                    throw new Cancel;
                }
            })
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalIconColor('danger')
            ->modalWidth('md')
            ->modalHeading(fn (Action $action): string => $action->getSelectedRecords()->isNotEmpty()
                ? '選択した'.$action->getSelectedRecords()->count().'件のレコードを削除しますか？'
                : number_format($this->getFilteredTableQuery()?->count() ?? 0).'件のレコードを一括削除しますか？')
            ->modalDescription(fn (Action $action): HtmlString => $action->getSelectedRecords()->isNotEmpty()
                ? DeleteImpact::description($this->appResource()::getModel(), $action->getSelectedRecords()->map(fn (Model $record): int|string => $record->getKey())->values()->all())
                : DeleteImpact::description($this->appResource()::getModel(), $this->bulkDeleteKeys(['all' => true]),
                    '一覧に表示されているすべてのレコード（絞り込み・検索の結果）が削除されます。'.DeleteImpact::PARTS))
            ->modalSubmitAction(fn (Action $action): Action => $action->label($this->skippableCount() > 0 ? 'すべて削除する' : '削除する')->color('danger'))
            // records with records to look at first (RecordDeletion::reviewUnlinking(), e.g. 受注 with 売上): delete them too, or skip them
            ->extraModalFooterActions(fn (Action $action): array => $this->skippableCount() > 0
                ? [$action->makeModalSubmitAction('skipLinked', ['skip' => true])
                    ->label(implode('・', array_map(fn (string $app): string => preg_replace('/^[0-9A-Z-]+\.\s*/u', '', $app) ?? $app,
                        app(RecordDeletion::class)->linkedApps($this->appResource()::getModel()))).'のレコードがある'.$this->skippableCount().'件を除いて削除する')
                    ->color('gray')]
                : [])
            ->modalCancelActionLabel('キャンセル')
            ->action(fn (Action $action, array $arguments) => $this->replaceMountedAction('confirmBulkDelete', [
                ...$this->bulkDeleteTarget($action),
                ...(($arguments['skip'] ?? false) ? ['skip' => true] : []),
            ]));
    }

    /**
     * The checked records, or the whole list of 一括削除.
     *
     * @return array{keys: list<int|string>}|array{all: true}
     */
    private function bulkDeleteTarget(Action $action): array
    {
        return $action->getSelectedRecords()->isNotEmpty()
            ? ['keys' => $action->getSelectedRecords()->map(fn (Model $record): int|string => $record->getKey())->values()->all()]
            : ['all' => true];
    }

    /**
     * How many of the records about to be deleted have records to look at first (RecordDeletion::reviewUnlinking()) — 0 also when they
     * all have some (skipping them would delete nothing; キャンセル does that).
     */
    private function skippableCount(): int
    {
        $action = $this->getMountedAction();
        if (! $action instanceof Action || $action->getName() !== 'bulkDelete') {
            return 0;
        }
        // only apps whose records have such references (no query for the others)
        if (RecordDeletion::reviews($this->appResource()::getModel()) === []) {
            return 0;
        }
        $target = $this->bulkDeleteTarget($action);
        $memo = md5(serialize($target));
        if (! isset($this->skippableCounts[$memo])) {
            $keys = $this->bulkDeleteKeys($target);
            $linked = count(app(RecordDeletion::class)->keysWithLinked($this->appResource()::getModel(), $keys));
            $this->skippableCounts[$memo] = $linked < count($keys) ? $linked : 0;
        }

        return $this->skippableCounts[$memo];
    }

    /** 一括削除 / 選択したレコードを削除, second step: 「この操作は取り消せません」, then the records are deleted. */
    public function confirmBulkDeleteAction(): Action
    {
        return Action::make('confirmBulkDelete')
            ->visible(fn (array $arguments): bool => $this->appResource()::canDeleteAny() && (! ($arguments['all'] ?? false) || $this->canBulkDelete()))
            ->requiresConfirmation()
            ->color('danger')
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalIconColor('danger')
            ->modalWidth('md')
            ->modalHeading(fn (array $arguments): string => '本当に'.number_format(count($this->bulkDeleteKeys($arguments))).'件のレコードを削除しますか？')
            ->modalDescription('この操作は取り消せません。')
            ->modalSubmitActionLabel('削除する')
            ->modalCancelActionLabel('キャンセル')
            ->action(function (array $arguments): void {
                $keys = $this->bulkDeleteKeys($arguments);
                $this->deleteRecords($keys, count($this->bulkDeleteKeys([...$arguments, 'skip' => false])) - count($keys));
                $this->deselectAllTableRecords();
            });
    }

    /**
     * The records a 一括削除 / 選択したレコードを削除 is about: the checked ones, or every record of the list as filtered
     * and searched (一括削除 only); with `skip`, without those that have records to look at first (RecordDeletion::reviewUnlinking()).
     *
     * @param  array<string, mixed>  $arguments
     * @return list<int|string>
     */
    private function bulkDeleteKeys(array $arguments): array
    {
        if (! ($arguments['all'] ?? false)) {
            $keys = array_values(array_filter((array) ($arguments['keys'] ?? []), is_scalar(...)));
        } else {
            $query = $this->canBulkDelete() ? $this->getFilteredTableQuery() : null;
            $keys = $query === null ? [] : $query->pluck($query->getModel()->getQualifiedKeyName())->all();
        }

        if (! ($arguments['skip'] ?? false) || $keys === []) {
            return $keys;
        }

        $linked = array_flip(array_map(strval(...), app(RecordDeletion::class)->keysWithLinked($this->appResource()::getModel(), $keys)));

        return array_values(array_filter($keys, fn (int|string $key): bool => ! isset($linked[(string) $key])));
    }

    /**
     * Deletes the records the user may delete, one by one so their parts go with them; records other records still
     * use are kept (RecordDeletion) and counted in the message.
     *
     * @param  list<int|string>  $keys
     * @param  int  $skipped  records left out with 「…のあるレコードを除いて削除する」
     */
    private function deleteRecords(array $keys, int $skipped = 0): void
    {
        $resource = $this->appResource();
        $deletion = app(RecordDeletion::class);
        $deleted = 0;
        $kept = [];

        // one transaction (R4): an error part way through deletes nothing; records that may not go are only kept
        DB::transaction(function () use ($keys, $resource, $deletion, &$deleted, &$kept): void {
            foreach (array_chunk($keys, 200) as $chunk) {
                foreach ($resource::getEloquentQuery()->whereKey($chunk)->get() as $record) {
                    if (! $resource::canDelete($record)) {
                        continue;
                    }

                    $reason = $deletion->delete($record);
                    $reason === null ? $deleted++ : $kept[] = $reason;
                }
            }
        });

        $this->cancelInlineEdit();
        $this->resetPage($this->getTablePaginationPageName());

        Done::make(
            $deleted.'件のレコードを削除しました',
            '削除は完了し、一覧から取り除きました。'.($skipped > 0 ? 'ほかの'.$skipped.'件は削除せずに残しています。' : ''),
            $kept !== [] ? '削除できなかったレコードは、下のお知らせで理由を確認してください。' : null,
        )->send();
        if ($kept !== []) {
            Notification::make()->danger()->persistent()
                ->title(count($kept).'件のレコードは他のレコードで使われているため削除できませんでした')
                ->body($kept[0])
                ->send();
        }
    }
}
