<?php

declare(strict_types=1);

namespace Modules\Core\Filament\AppPages\Concerns\Lists;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Livewire\Attributes\Locked;
use Modules\Core\Application\Access\AccessRequests;
use Modules\Core\Domain\Search\SearchCorrection;
use Modules\Core\Domain\Search\SearchText;
use Modules\Core\Filament\AppResource;
use Throwable;

/**
 * An app list with no rows (user 2026-12-16, the 10 states) says why and offers one next step — never just 「…がありません」:
 * - a search found nothing: the list first tries the search with its typo fixed (SearchCorrection, from the values the
 *   list can show) and shows those rows with 「“…”の検索結果を表示しています · “…”で検索する」
 *   (core::filament.search-correction); without a fix it names the columns to try and offers 検索を解除 (and
 *   絞り込みを解除 when the list is filtered);
 * - 絞り込む / the 一覧's conditions leave nothing: 絞り込みを解除;
 * - the app has records but none the user may see (レコードのアクセス権): 権限を依頼する;
 * - the app has no records yet: 新規 (or 権限を依頼する for a user who may not add).
 * The reason costs a query only when the list is empty (speed first).
 *
 * Part of Modules\Core\Filament\AppPages\AppListRecords (the shared app list).
 */
trait ListEmptyState
{
    /** The search as typed while the list shows its corrected form (null: the search is shown as typed). */
    #[Locked]
    public ?string $searchTypedAs = null;

    /** 「“…”で検索する」: the typed search is kept, without a correction. */
    #[Locked]
    public bool $searchExact = false;

    /** Values compared per column when correcting a search (on an empty result only). */
    /** The empty list of a search or 絞り込む (user 2026-12-16: this message only, no 絞り込みを解除). */
    public const NO_MATCH = '条件に合うレコードはありません';

    public const NO_MATCH_HINT = '条件を解除するか、ほかの一覧に切り替えてください。';

    private const CORRECTION_VALUES = 3000;

    /** Columns compared at most (one query each). */
    private const CORRECTION_COLUMNS = 4;

    /** @var array{0: string, 1: string, 2: string|null}|null heading, text, action key — once per render */
    private ?array $emptyReason = null;

    public function updatedTableSearch(): void
    {
        $this->searchTypedAs = null;
        $this->searchExact = false;
        parent::updatedTableSearch();
    }

    /** 「“…”で検索する」: back to the search as it was typed. */
    public function searchAsTyped(): void
    {
        if ($this->searchTypedAs === null) {
            return;
        }
        $this->tableSearch = $this->searchTypedAs;
        $this->searchTypedAs = null;
        $this->searchExact = true;
        $this->resetPage($this->getTablePaginationPageName());
    }

    public function clearListSearch(): void
    {
        $this->searchColumn = null;
        $this->resetTableSearch();
        $this->searchTypedAs = null;
        $this->searchExact = false;
    }

    /**
     * The page of rows; an empty search result is tried once more with the typo fixed.
     *
     * @param  Builder<Model>  $query
     * @param  callable(Builder<Model>): (Paginator<int, Model>|CursorPaginator<int, Model>)  $paginate
     * @return Paginator<int, Model>|CursorPaginator<int, Model>
     */
    protected function withSearchCorrection(Builder $query, callable $paginate): Paginator|CursorPaginator
    {
        $records = $paginate($query);
        $typed = (string) $this->tableSearch;
        if (! $records instanceof LengthAwarePaginator || $records->total() > 0 || $typed === '' || $this->searchExact || $this->searchTypedAs !== null) {
            return $records;
        }

        $corrected = SearchCorrection::correct($typed, $this->searchCandidates());
        if ($corrected === null || SearchText::normalize($corrected) === SearchText::normalize($typed)) {
            return $records;
        }

        $this->tableSearch = $corrected;
        $again = $paginate($this->getFilteredSortedTableQuery() ?? $query);
        if ($again instanceof LengthAwarePaginator && $again->total() > 0) {
            $this->searchTypedAs = $typed;

            return $again;
        }
        $this->tableSearch = $typed;

        return $records;
    }

    /** The empty state of the table: why, and the one next step. */
    protected function configureEmptyState(Table $table): Table
    {
        return $table
            ->emptyStateIcon(fn (): Heroicon => match ($this->emptyReason()[2]) {
                'search' => Heroicon::OutlinedMagnifyingGlass,
                'filter' => Heroicon::OutlinedFunnel,
                'access' => Heroicon::OutlinedLockClosed,
                default => Heroicon::OutlinedDocumentPlus,
            })
            ->emptyStateHeading(fn (): string => $this->emptyReason()[0])
            ->emptyStateDescription(fn (): string => $this->emptyReason()[1])
            ->emptyStateActions([
                Action::make('emptyClearSearch')->label('検索を解除')->icon(Heroicon::OutlinedXMark)
                    ->visible(fn (): bool => $this->emptyReason()[2] === 'search')
                    ->action(fn () => $this->clearListSearch()),
                Action::make('emptyCreate')->label('レコードを登録する')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => $this->emptyReason()[2] === 'create')
                    ->url(fn (): ?string => $this->appResource()::newRecordUrl()),
                Action::make('emptyRequestAccess')->label('権限を依頼する')->icon(Heroicon::OutlinedKey)
                    ->visible(fn (): bool => $this->emptyReason()[2] === 'access')
                    ->action(function (): void {
                        $user = auth()->user();
                        if ($user instanceof User) {
                            app(AccessRequests::class)->send($user, request()->header('Referer') ?: $this->appResource()::getUrl('index'), null, $this->appResource()::displayName().'のレコードの表示・追加');
                        }
                        Notification::make()->success()->title('権限を依頼しました')->body(AccessRequests::SENT)->send();
                    }),
            ]);
    }

    /** @return array{0: string, 1: string, 2: string|null} heading, text, next step (search / filter / access / create) */
    private function emptyReason(): array
    {
        if ($this->emptyReason !== null) {
            return $this->emptyReason;
        }

        /** @var class-string<AppResource> $resource */
        $resource = $this->appResource();
        $app = $resource::displayName();
        $search = trim((string) $this->tableSearch);

        // a search or 絞り込む that found nothing: one plain message for both (user 2026-12-16)
        if ($search !== '') {
            return $this->emptyReason = [self::NO_MATCH, self::NO_MATCH_HINT, 'search'];
        }

        // one query, only while the list is empty: does the app have records at all? (none = first use, whatever the 一覧)
        $model = $this->getTable()->getModel();
        $exists = false;
        try {
            $exists = $model::query()->exists();
        } catch (QueryException) {
            // a list without its own table (e.g. calculated rows): treated as having none
        } catch (Throwable $exception) {
            report($exception);
        }

        if ($exists && $this->activeFilter()->hasConditions()) {
            return $this->emptyReason = [self::NO_MATCH, self::NO_MATCH_HINT, 'filter'];
        }

        if ($exists) {
            return $this->emptyReason = [
                '表示できるレコードはありません',
                'レコードはありますが、アクセス権の設定により、あなたには表示されていません。必要な場合は管理者に依頼してください。',
                'access',
            ];
        }

        return $this->emptyReason = $resource::canCreate()
            ? ['まだレコードがありません', '「'.$app.'」に最初のレコードを登録すると、ここに一覧で表示されます。', 'create']
            : ['まだレコードがありません', 'このアプリにレコードを登録する権限がないため、ここからは追加できません。必要な場合は管理者に依頼してください。', 'access'];
    }

    /**
     * Values the list can show in the searched columns (its own columns, and belongs-to columns such as customer.name),
     * read from the rows the user may see — compared by SearchCorrection.
     *
     * @return list<string>
     */
    private function searchCandidates(): array
    {
        $base = $this->getTable()->getQuery();
        if ($base === null) {
            return [];
        }
        $this->applyFiltersToTableQuery($base);
        $model = $base->getModel();
        $columns = $this->activeSearchColumn() !== null ? [(string) $this->activeSearchColumn()] : $this->defaultSearchColumns();

        $values = [];
        foreach (array_slice($columns, 0, self::CORRECTION_COLUMNS) as $name) {
            try {
                if (! str_contains($name, '.')) {
                    if (in_array($name, self::databaseColumns($model), true)) {
                        $values = [...$values, ...(clone $base)->reorder()->toBase()->distinct()->whereNotNull($model->qualifyColumn($name))
                            ->limit(self::CORRECTION_VALUES)->pluck($model->qualifyColumn($name))->all()];
                    }

                    continue;
                }
                [$relation, $attribute] = explode('.', $name, 2);
                if (str_contains($attribute, '.') || ! method_exists($model, $relation)) {
                    continue;
                }
                $related = $model->{$relation}();
                if (! $related instanceof BelongsTo) {
                    continue;
                }
                $values = [...$values, ...$related->getRelated()->newQuery()
                    ->whereIn($related->getOwnerKeyName(), (clone $base)->reorder()->toBase()->select($model->qualifyColumn($related->getForeignKeyName())))
                    ->distinct()->limit(self::CORRECTION_VALUES)->pluck($attribute)->all()];
            } catch (QueryException) {
                // a column this list cannot read this way: not compared
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return array_values(array_unique(array_map('strval', array_filter($values, fn (mixed $value): bool => is_scalar($value) && $value !== ''))));
    }
}
