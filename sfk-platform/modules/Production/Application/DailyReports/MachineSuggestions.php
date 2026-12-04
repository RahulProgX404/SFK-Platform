<?php

declare(strict_types=1);

namespace Modules\Production\Application\DailyReports;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Cache\ReferenceCache;
use Modules\Orders\Models\Order;
use Modules\Production\Domain\DailyReports\ProductKey;
use Modules\Production\Models\DailyReport;

/**
 * 機械名 suggestions for a 注番 without 日報 yet (user 2026-12-04): the machines most used on earlier jobs with a similar
 * 品名, up to 3, most used first (the latest use breaks a tie). They lead the 機械名 choices; none is chosen.
 *
 * Similar: the same ProductKey; else, when no earlier job had it, the earlier keys that share the longest start with it
 * (at least PREFIX characters — 「アサヒプリテック長横浜営業所後納」 finds the other offices' 「アサヒプリテック長…」). Measured
 * on the legacy 日報 (2026-12-04, first machine of 5,036 jobs): the same key on 29% of the jobs, the right machine among
 * the 3 in 78%; the shared start on 18% more, right in 66%.
 *
 * Speed: one grouped query over all 日報 (品名 × machine) makes the whole map (about 1 s on the legacy data), kept in
 * the cache for hours — the habits of the machines change slowly, and a map rebuilt after every saved record
 * (DataCache) would be built all day. Once stale it is still served and rebuilt after the response (Cache::flexible),
 * so no one waits for it but the very first. A lookup reads only the keys of the same first PREFIX characters.
 */
final class MachineSuggestions
{
    public const LIMIT = 3;

    /** characters a 品名's key must share with an earlier one to borrow its machines */
    public const PREFIX = 6;

    /** machines kept per key (more than LIMIT: keys sharing a start add theirs up) */
    private const KEPT = 6;

    private const CACHE_KEY = 'production:machine-suggestions:v2';

    /** fresh for 6 hours; up to a day the kept map is served while a new one is built after the response */
    private const FRESH_SECONDS = 6 * 3600;

    private const STALE_SECONDS = 24 * 3600;

    /** @return list<int> */
    public function forProduct(?string $productName): array
    {
        $key = ProductKey::of($productName);
        if ($key === null) {
            return [];
        }

        $map = $this->map();
        if (isset($map['keys'][$key])) {
            return self::top($map['keys'][$key]);
        }

        // the earlier keys sharing the longest start (at least PREFIX characters), their uses added up
        $best = 0;
        $machines = [];
        foreach ($map['starts'][mb_substr($key, 0, self::PREFIX)] ?? [] as $other) {
            $shared = self::sharedLength($key, $other);
            if ($shared < $best) {
                continue;
            }
            if ($shared > $best) {
                [$best, $machines] = [$shared, []];
            }
            foreach ($map['keys'][$other] as $machine => [$uses, $latest]) {
                [$total, $last] = $machines[$machine] ?? [0, 0];
                $machines[$machine] = [$total + $uses, max($last, $latest)];
            }
        }

        return self::top($machines);
    }

    /** @return array{keys: array<string, array<int, array{0: int, 1: int}>>, starts: array<string, list<string>>} */
    private function map(): array
    {
        if (! ReferenceCache::enabled()) {
            return $this->build();
        }

        return Cache::flexible(self::CACHE_KEY, [self::FRESH_SECONDS, self::STALE_SECONDS], fn (): array => $this->build());
    }

    /** @return array{keys: array<string, array<int, array{0: int, 1: int}>>, starts: array<string, list<string>>} */
    private function build(): array
    {
        $reports = (new DailyReport)->getTable();
        $orders = (new Order)->getTable();
        $rows = DB::table($reports)
            ->join($orders, "{$orders}.id", '=', "{$reports}.order_id")
            ->whereNotNull("{$reports}.machine_id")
            ->whereNotNull("{$orders}.product_name")
            ->groupBy("{$orders}.product_name", "{$reports}.machine_id")
            ->get(["{$orders}.product_name as product", "{$reports}.machine_id as machine", DB::raw('COUNT(*) as uses'), DB::raw("MAX({$reports}.id) as latest")]);

        /** @var array<string, array<int, array{0: int, 1: int}>> $keys key => machine => [uses, latest] */
        $keys = [];
        foreach ($rows as $row) {
            $key = ProductKey::of(is_string($row->product) ? $row->product : null);
            if ($key === null) {
                continue;
            }
            $machine = (int) $row->machine;
            [$uses, $latest] = $keys[$key][$machine] ?? [0, 0];
            $keys[$key][$machine] = [$uses + (int) $row->uses, max($latest, (int) $row->latest)];
        }

        $starts = [];
        foreach ($keys as $key => $machines) {
            $keys[$key] = array_slice(self::sorted($machines), 0, self::KEPT, true);
            if (mb_strlen($key) >= self::PREFIX) {
                $starts[mb_substr($key, 0, self::PREFIX)][] = $key;
            }
        }

        return ['keys' => $keys, 'starts' => $starts];
    }

    /**
     * @param  array<int, array{0: int, 1: int}>  $machines
     * @return list<int>
     */
    private static function top(array $machines): array
    {
        return array_slice(array_keys(self::sorted($machines)), 0, self::LIMIT);
    }

    /**
     * Most used first, the latest use breaking a tie.
     *
     * @param  array<int, array{0: int, 1: int}>  $machines
     * @return array<int, array{0: int, 1: int}>
     */
    private static function sorted(array $machines): array
    {
        uksort($machines, fn (int $a, int $b): int => [$machines[$b][0], $machines[$b][1]] <=> [$machines[$a][0], $machines[$a][1]]);

        return $machines;
    }

    /** characters two keys share from their start */
    private static function sharedLength(string $a, string $b): int
    {
        $a = mb_str_split($a);
        $b = mb_str_split($b);
        $shared = 0;
        while (isset($a[$shared], $b[$shared]) && $a[$shared] === $b[$shared]) {
            $shared++;
        }

        return $shared;
    }
}
