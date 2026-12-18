<?php

declare(strict_types=1);

namespace Modules\Core\Application\Records;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Application\Audit\SecurityLog;
use Modules\Core\Filament\AppResource;
use Throwable;

/**
 * Deleting a record from any screen. The parts of a record (its rows, 変更履歴, コメント, sub-tables) go with it — their
 * foreign keys cascade. A record other records still refer to through a blocking foreign key (e.g. a 取引先 used by
 * orders and sales, a 機械 used by daily reports) is not deleted: blocker() names what uses it, so the screens can say
 * so instead of failing. impact() tells the delete confirmations what deleting does to the records of other apps.
 */
final class RecordDeletion
{
    /** @var list<array{table: string, column: string, foreign_table: string, on_delete: string}>|null */
    private ?array $keys = null;

    /** @var array<string, string>|null table => app name */
    private ?array $apps = null;

    /** @var array<string, class-string<AppResource>>|null table => the app screen of its records */
    private ?array $resources = null;

    /** Links to the records of a reviewed reference shown in one delete confirmation (reviewUnlinking()). */
    public const LINK_LIMIT = 30;

    /** How long the migration state (the key of the cached foreign keys) is trusted before it is read again. */
    private const MIGRATION_STATE_MINUTES = 5;

    /** @var array<class-string<Model>, class-string<DeletionGuard>> the modules' business rules about deleting */
    private static array $guards = [];

    /** @var array<class-string<Model>, array<string, string>> model => table => column, see reviewUnlinking() */
    private static array $reviews = [];

    /**
     * Records of `$table` that point at a `$model` through `$column` (set null on delete) are shown as links in its delete
     * confirmations, and the user chooses to delete or not: 削除する / 削除しない for one record, 「…のレコードがある
     * N件を除いて削除する」 next to すべて削除する for several (user 2026-12-11: a 受注 with 売上). Registered at boot by
     * the module that owns `$table`.
     *
     * @param  class-string<Model>  $model
     */
    public static function reviewUnlinking(string $model, string $table, string $column): void
    {
        self::$reviews[$model][$table] = $column;
    }

    /**
     * The references reviewed before deleting a `$model` (reviewUnlinking()): table => column.
     *
     * @param  class-string<Model>|Model  $model
     * @return array<string, string>
     */
    public static function reviews(string|Model $model): array
    {
        return self::$reviews[is_string($model) ? $model : $model::class] ?? [];
    }

    /** A module's rules about deleting records of `$model` (registered at boot). */
    public static function guard(string $model, string $guard): void
    {
        self::$guards[$model] = $guard;
    }

    /** Why the record cannot be deleted (what still uses it), or null when it can. */
    public function blocker(Model $record): ?string
    {
        if (($reason = self::guardOf($record)?->blocker($record)) !== null) {
            return $reason;
        }

        $uses = [];
        $deletesWith = self::deletesWith($record);
        foreach ($this->referencesTo($record->getTable()) as $key) {
            if ($key['on_delete'] !== 'restrict' || ($deletesWith[$key['table']] ?? null) === $key['column']) {
                continue;
            }

            $count = DB::table($key['table'])->where($key['column'], $record->getKey())->count();
            if ($count > 0) {
                $label = $this->label($key['table']);
                $uses[$label] = ($uses[$label] ?? 0) + $count;
            }
        }

        if ($uses === []) {
            return null;
        }

        $list = implode('、', array_map(fn (string $label, int $count): string => $label.'（'.$count.'件）', array_keys($uses), $uses));

        return 'このレコードは次で使われているため削除できません：'.$list;
    }

    /** Deletes the record with its parts; returns why it was not deleted, or null when it was. */
    public function delete(Model $record): ?string
    {
        if (($reason = $this->blocker($record)) !== null) {
            return $reason;
        }

        try {
            DB::transaction(fn () => $record->delete());
        } catch (QueryException $exception) {
            // a reference the check above could not see (e.g. added by a hook while deleting)
            if (self::isForeignKeyViolation($exception)) {
                return 'このレコードは他のレコードで使われているため削除できません。';
            }

            throw $exception;
        }
        // the record's 変更履歴 goes with it: the log keeps who deleted what (SEC-002)
        SecurityLog::record(SecurityLog::RECORD_DELETED, ['table' => $record->getTable(), 'id' => $record->getKey()]);

        return null;
    }

    /**
     * What deleting the records does to the records of other apps, for the warning of the delete confirmations — by
     * app: records deleted with them (cascading keys), rows of other apps' records deleted with them (DeletesWith),
     * records whose reference to them is emptied (set null), and records that keep them from being deleted (blocking
     * keys). The records' own parts (rows, sub-tables, 変更履歴, コメント) are not listed. A reference the model reviews
     * (reviewUnlinking()) also carries links to its records the user may open (`groups`) and how many are not linked
     * (`hidden`).
     *
     * @param  class-string<Model>|Model  $model
     * @param  list<int|string>  $keys
     * @return list<array{app: string, text: string, blocks: bool, groups?: list<array{owner: string|null, links: list<array{label: string, url: string}>}>, hidden?: int}>
     */
    public function impact(string|Model $model, array $keys): array
    {
        $model = is_string($model) ? new $model : $model;
        $apps = $this->apps();
        $deletesWith = self::deletesWith($model);
        $impact = [];
        $references = [];

        foreach ($keys === [] ? [] : $this->referencesTo($model->getTable()) as $key) {
            $isApp = isset($apps[$key['table']]);
            $deleted = $key['on_delete'] === 'cascade' || ($deletesWith[$key['table']] ?? null) === $key['column'];
            $blocks = ! $deleted && $key['on_delete'] === 'restrict';
            // rows of another app's records (e.g. 納品書 rows of a 売上); rows cascading with ours are our own parts
            $parent = $isApp ? null : $this->parentKey($key['table'], $model->getTable());
            if (! $isApp && ! $blocks && ($parent === null || $key['on_delete'] === 'cascade')) {
                continue;
            }
            $references[] = ['key' => $key, 'isApp' => $isApp, 'deleted' => $deleted, 'blocks' => $blocks, 'parent' => $parent];
        }

        $counts = $this->counts($references, $keys);
        foreach ($references as $index => ['key' => $key, 'isApp' => $isApp, 'deleted' => $deleted, 'blocks' => $blocks, 'parent' => $parent]) {
            $count = $counts[$index];
            if ($count === 0) {
                continue;
            }

            $row = [
                'app' => $isApp ? $apps[$key['table']] : ($parent !== null ? $apps[$parent['foreign_table']] : '関連データ'),
                'text' => match (true) {
                    $blocks => $count.'件のレコードで使われています（使われているレコードは削除されません）',
                    $deleted && $isApp => $count.'件のレコードが削除されます',
                    $deleted => $count.'件のレコードから明細が削除されます',
                    $isApp => $count.'件のレコードとの関連付けが解除されます',
                    default => $count.'件のレコードの明細との関連付けが解除されます',
                },
                'blocks' => $blocks,
            ];
            // records the user should look at first (reviewUnlinking()): links, by the record they belong to
            if ($isApp && (self::reviews($model)[$key['table']] ?? null) === $key['column']) {
                $row['groups'] = $this->linkGroups($model, $key['table'], $key['column'], $keys);
                $row['hidden'] = max(0, $count - array_sum(array_map(fn (array $group): int => count($group['links']), $row['groups'])));
            }
            $impact[] = $row;
        }

        return $keys === [] ? $impact : [...$impact, ...(self::guardOf($model)?->impact($keys) ?? [])];
    }

    /**
     * Of the keys, those with records in a reviewed reference (reviewUnlinking()) — all of them, also the records the
     * user may not open: what 「…を除いて削除する」 of a bulk delete skips.
     *
     * @param  class-string<Model>|Model  $model
     * @param  list<int|string>  $keys
     * @return list<int|string>
     */
    public function keysWithLinked(string|Model $model, array $keys): array
    {
        $model = is_string($model) ? new $model : $model;
        $found = [];
        foreach (self::reviews($model) as $table => $column) {
            foreach (array_chunk($keys, 1000) as $chunk) {
                foreach (DB::table($table)->whereIn($column, $chunk)->distinct()->pluck($column) as $key) {
                    $found[(string) $key] = $key;
                }
            }
        }

        return array_values(array_filter($keys, fn (int|string $key): bool => isset($found[(string) $key])));
    }

    /**
     * The app names of the reviewed references (reviewUnlinking()), e.g. 06. 売上入力 for a 受注.
     *
     * @param  class-string<Model>|Model  $model
     * @return list<string>
     */
    public function linkedApps(string|Model $model): array
    {
        $model = is_string($model) ? new $model : $model;
        $apps = $this->apps();

        return array_values(array_unique(array_map(fn (string $table): string => $apps[$table] ?? '関連データ', array_keys(self::reviews($model)))));
    }

    /**
     * Links to the records of `$table` that point at the keys — only those the user may open (the app's onlyVisible()),
     * at most LINK_LIMIT — grouped by the record they point at (its title only when there are several keys).
     *
     * @param  list<int|string>  $keys
     * @return list<array{owner: string|null, links: list<array{label: string, url: string}>}>
     */
    private function linkGroups(Model $model, string $table, string $column, array $keys): array
    {
        $resource = $this->resources()[$table] ?? null;
        if ($resource === null) {
            return [];
        }

        $related = $resource::getModel();
        $records = $resource::onlyVisible($related::query())
            ->whereIn($column, array_slice($keys, 0, 1000))
            ->orderBy($column)
            ->orderBy((new $related)->getKeyName())
            ->limit(self::LINK_LIMIT)
            ->get();
        if ($records->isEmpty()) {
            return [];
        }

        /** @var array<string, string> $owners key => title of the records the links belong to */
        $owners = [];
        $ownerResource = $this->resources()[$model->getTable()] ?? null;
        if (count($keys) > 1 && $ownerResource !== null) {
            foreach ($model->newQuery()->whereKey($records->pluck($column)->unique()->values()->all())->get() as $owner) {
                $owners[(string) $owner->getKey()] = (string) $ownerResource::getRecordTitle($owner);
            }
        }

        /** @var array<string, list<array{label: string, url: string}>> $links owner key => links */
        $links = [];
        foreach ($records as $record) {
            $links[(string) $record->getAttribute($column)][] = [
                'label' => (string) $resource::getRecordTitle($record),
                'url' => (string) $resource::getUrl('view', ['record' => $record]),
            ];
        }

        $groups = [];
        foreach ($links as $owner => $ownerLinks) {
            $groups[] = ['owner' => count($keys) > 1 ? ($owners[(string) $owner] ?? null) : null, 'links' => $ownerLinks];
        }

        return $groups;
    }

    private static function guardOf(Model $model): ?DeletionGuard
    {
        $guard = self::$guards[$model::class] ?? null;

        return $guard === null ? null : app($guard);
    }

    private static function isForeignKeyViolation(QueryException $exception): bool
    {
        return $exception->getCode() === '23503' || str_contains($exception->getMessage(), 'FOREIGN KEY constraint failed');
    }

    /**
     * The count of every reference, in one query (one round trip — the 削除 dialog asked one per table, 2026-12-16);
     * keys beyond one IN list are counted table by table.
     *
     * @param  list<array{key: array{table: string, column: string, foreign_table: string, on_delete: string}, parent: array{table: string, column: string, foreign_table: string, on_delete: string}|null}>  $references
     * @param  list<int|string>  $keys
     * @return list<int>
     */
    private function counts(array $references, array $keys): array
    {
        if ($references === []) {
            return [];
        }
        if (count($keys) > 1000) {
            return array_map(fn (array $reference): int => $this->count($reference['key']['table'], $reference['key']['column'], $keys, $reference['parent']['column'] ?? null), $references);
        }

        $query = DB::query();
        foreach ($references as $index => $reference) {
            $rows = DB::table($reference['key']['table'])->whereIn($reference['key']['column'], $keys);
            $distinct = $reference['parent']['column'] ?? null;
            $query->selectSub($distinct === null ? $rows->selectRaw('count(*)') : $rows->selectRaw('count(distinct '.$rows->getGrammar()->wrap($distinct).')'), 'c'.$index);
        }
        $row = (array) $query->first();

        return array_map(fn (int $index): int => (int) ($row['c'.$index] ?? 0), array_keys($references));
    }

    /**
     * Rows referring to the keys; with $distinct, the number of records they belong to.
     *
     * @param  list<int|string>  $keys
     */
    private function count(string $table, string $column, array $keys, ?string $distinct): int
    {
        $count = 0;
        $parents = [];
        foreach (array_chunk($keys, 1000) as $chunk) {
            $query = DB::table($table)->whereIn($column, $chunk);
            if ($distinct === null) {
                $count += $query->count();
            } else {
                $parents += array_flip($query->distinct()->pluck($distinct)->filter()->all());
            }
        }

        return $distinct === null ? $count : count($parents);
    }

    /** @return array<string, string> table => column of the rows the model deletes itself (DeletesWith) */
    private static function deletesWith(Model $model): array
    {
        return $model instanceof DeletesWith ? $model::deletesWith() : [];
    }

    /** @return list<array{table: string, column: string, foreign_table: string, on_delete: string}> */
    private function referencesTo(string $table): array
    {
        return array_values(array_filter($this->foreignKeys(), fn (array $key): bool => $key['foreign_table'] === $table));
    }

    /**
     * The key of a table of rows to the app record they belong to (cascading), other than one to $except.
     *
     * @return array{table: string, column: string, foreign_table: string, on_delete: string}|null
     */
    private function parentKey(string $table, string $except): ?array
    {
        $apps = $this->apps();
        foreach ($this->foreignKeys() as $key) {
            if ($key['table'] === $table && $key['on_delete'] === 'cascade' && $key['foreign_table'] !== $except && isset($apps[$key['foreign_table']])) {
                return $key;
            }
        }

        return null;
    }

    /**
     * The single-column foreign keys of the schema, on_delete as cascade / set null / restrict (restrict and no action
     * block the delete); read from the schema once per migration state and kept in the cache store.
     * Speed (2026-12-16): the schema was read table by table (~100 queries, 9 s against the remote database each time
     * the day's cache had run out) when a 削除 dialog opened — now one catalog query on PostgreSQL, kept until the
     * next migration; the migration state itself is looked up at most every few minutes.
     *
     * @return list<array{table: string, column: string, foreign_table: string, on_delete: string}>
     */
    private function foreignKeys(): array
    {
        if ($this->keys !== null) {
            return $this->keys;
        }

        $connection = DB::getDefaultConnection();
        $state = Cache::remember('core:migration-state:'.$connection, now()->addMinutes(self::MIGRATION_STATE_MINUTES), function (): string {
            try {
                return (string) DB::table('migrations')->max('id');
            } catch (Throwable $exception) {
                report($exception); // e.g. before the first migration: the foreign keys are read again later

                return '0';
            }
        });

        return $this->keys = Cache::rememberForever('core:foreign-keys:'.$connection.':'.$state, fn (): array => DB::connection()->getDriverName() === 'pgsql'
            ? $this->foreignKeysOfPostgres()
            : $this->foreignKeysOfSchema());
    }

    /** @return list<array{table: string, column: string, foreign_table: string, on_delete: string}> one catalog query */
    private function foreignKeysOfPostgres(): array
    {
        $rows = DB::select(<<<'SQL'
            select c.relname as "table", a.attname as "column", f.relname as foreign_table, k.confdeltype as on_delete
            from pg_constraint k
            join pg_class c on c.oid = k.conrelid
            join pg_namespace n on n.oid = c.relnamespace
            join pg_class f on f.oid = k.confrelid
            join pg_attribute a on a.attrelid = k.conrelid and a.attnum = k.conkey[1]
            where k.contype = 'f' and n.nspname = current_schema() and cardinality(k.conkey) = 1
            order by c.relname, a.attname
            SQL);

        return array_map(fn (object $row): array => [
            'table' => (string) $row->table,
            'column' => (string) $row->column,
            'foreign_table' => (string) $row->foreign_table,
            'on_delete' => match ((string) $row->on_delete) {
                'c' => 'cascade',
                'n' => 'set null',
                default => 'restrict',
            },
        ], $rows);
    }

    /** @return list<array{table: string, column: string, foreign_table: string, on_delete: string}> other databases (SQLite in tests) */
    private function foreignKeysOfSchema(): array
    {
        $keys = [];
        foreach (array_column(Schema::getTables(), 'name') as $table) {
            foreach (Schema::getForeignKeys($table) as $key) {
                if (count($key['columns']) !== 1) {
                    continue;
                }

                $onDelete = strtolower((string) $key['on_delete']);
                $keys[] = [
                    'table' => (string) $table,
                    'column' => (string) $key['columns'][0],
                    'foreign_table' => (string) $key['foreign_table'],
                    'on_delete' => in_array($onDelete, ['cascade', 'set null'], true) ? $onDelete : 'restrict',
                ];
            }
        }

        return $keys;
    }

    /** The app a table belongs to (its records, or the rows of its records), else 関連データ. */
    private function label(string $table): string
    {
        $apps = $this->apps();
        if (isset($apps[$table])) {
            return $apps[$table];
        }

        // rows of a record (e.g. order_papers of an order): the app of the record they belong to
        $parent = $this->parentKey($table, '');

        return $parent !== null ? $apps[$parent['foreign_table']] : '関連データ';
    }

    /** @return array<string, string> table => app name, from the app screens of every dashboard */
    private function apps(): array
    {
        return $this->apps ??= array_map(fn (string $resource): string => $resource::displayName(), $this->resources());
    }

    /** @return array<string, class-string<AppResource>> table => the app screen of its records (first panel wins) */
    private function resources(): array
    {
        if ($this->resources !== null) {
            return $this->resources;
        }

        $this->resources = [];
        foreach (Filament::getPanels() as $panel) {
            foreach ($panel->getResources() as $resource) {
                if (is_subclass_of($resource, AppResource::class)) {
                    $model = $resource::getModel();
                    $this->resources[(new $model)->getTable()] ??= $resource;
                }
            }
        }

        return $this->resources;
    }
}
