<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Search;

/**
 * The typo fix of a search that found nothing (user 2026-12-16, no results: "fix the typo for them"): each word of the
 * search is compared with the values the list can show; a word found in none of them is replaced by the closest piece of
 * a value (approximate substring match, Sellers' algorithm) when at most about a quarter of its characters differ.
 * Comparison ignores case, 全角 / 半角 and ひらがな / カタカナ, character by character, so the piece taken from a value
 * keeps its own spelling. Framework-free; the caller reads the values (Application\Search\SearchSuggester).
 */
final class SearchCorrection
{
    /** Words shorter than this are not corrected (too many near values). */
    private const MIN_LENGTH = 2;

    /**
     * The corrected search, or null when every word is found as typed or a word has no close value.
     *
     * @param  iterable<string>  $values
     */
    public static function correct(string $search, iterable $values): ?string
    {
        $words = SearchText::words($search);
        if ($words === []) {
            return null;
        }

        $prepared = [];
        foreach ($values as $value) {
            $value = trim((string) $value);
            if ($value !== '') {
                $prepared[] = [self::chars($value), self::chars(self::comparable($value))];
            }
        }
        if ($prepared === []) {
            return null;
        }

        $changed = false;
        $result = [];
        foreach ($words as $word) {
            $fixed = self::correctWord($word, $prepared);
            if ($fixed === null) {
                return null;
            }
            $changed = $changed || $fixed !== $word;
            $result[] = $fixed;
        }

        return $changed ? implode(' ', $result) : null;
    }

    /**
     * @param  list<array{0: list<string>, 1: list<string>}>  $values  original and comparable characters
     */
    private static function correctWord(string $word, array $values): ?string
    {
        $needle = self::chars(self::comparable($word));
        $length = count($needle);
        $joined = implode('', $needle);
        foreach ($values as [, $comparable]) {
            if (str_contains(implode('', $comparable), $joined)) {
                return $word;
            }
        }
        if ($length < self::MIN_LENGTH || preg_match('/^[\d\-\/.,:]+$/u', $word) === 1) {
            return null;
        }

        $limit = max(1, intdiv($length, 4));
        $best = null;
        foreach ($values as [$original, $comparable]) {
            $match = self::closest($needle, $comparable, $limit);
            if ($match !== null && ($best === null || $match[0] < $best[0] || ($match[0] === $best[0] && abs(($match[2] - $match[1]) - $length) < abs(($best[2] - $best[1]) - $length)))) {
                $best = [$match[0], $match[1], $match[2], $original];
                if ($match[0] === 1 && $length === $match[2] - $match[1]) {
                    break;
                }
            }
        }
        if ($best === null) {
            return null;
        }

        return trim(implode('', array_slice($best[3], $best[1], $best[2] - $best[1])));
    }

    /**
     * The piece of $text closest to $needle: [distance, start, end] or null above $limit (Sellers: edit distance where the
     * piece may start anywhere in the text).
     *
     * @param  list<string>  $needle
     * @param  list<string>  $text
     * @return array{0: int, 1: int, 2: int}|null
     */
    private static function closest(array $needle, array $text, int $limit): ?array
    {
        $m = count($needle);
        $n = count($text);
        if ($n === 0 || $n < $m - $limit) {
            return null;
        }
        // previous column: distance and start of the piece ending here
        $distance = range(0, $m);
        $start = array_fill(0, $m + 1, 0);
        $best = null;
        for ($j = 1; $j <= $n; $j++) {
            $nextDistance = [0];
            $nextStart = [$j];
            for ($i = 1; $i <= $m; $i++) {
                $substitute = $distance[$i - 1] + ($needle[$i - 1] === $text[$j - 1] ? 0 : 1);
                $delete = $distance[$i] + 1;
                $insert = $nextDistance[$i - 1] + 1;
                if ($substitute <= $delete && $substitute <= $insert) {
                    $nextDistance[$i] = $substitute;
                    $nextStart[$i] = $start[$i - 1];
                } elseif ($delete <= $insert) {
                    $nextDistance[$i] = $delete;
                    $nextStart[$i] = $start[$i];
                } else {
                    $nextDistance[$i] = $insert;
                    $nextStart[$i] = $nextStart[$i - 1];
                }
            }
            $distance = $nextDistance;
            $start = $nextStart;
            // a piece never starts or ends on a space (「角2封筒 」 for 角2封筒白 would drop the 白)
            if ($distance[$m] <= $limit && trim($text[$j - 1]) !== '' && trim($text[$start[$m]] ?? '') !== '' && ($best === null || self::better($distance[$m], $j - $start[$m], $best[0], $best[2] - $best[1], $m))) {
                $best = [$distance[$m], $start[$m], $j];
            }
        }

        return $best !== null && $best[0] > 0 ? $best : null;
    }

    /**
     * Whether a piece beats the best one so far: fewer differences, then a length nearer to the typed word, then the
     * longer piece (it drops nothing that was typed) — 「envelpoe」 → envelope, not envelo.
     */
    private static function better(int $distance, int $length, int $bestDistance, int $bestLength, int $typed): bool
    {
        if ($distance !== $bestDistance) {
            return $distance < $bestDistance;
        }
        $gap = abs($length - $typed);
        $bestGap = abs($bestLength - $typed);

        return $gap !== $bestGap ? $gap < $bestGap : $length > $bestLength;
    }

    /** One character for one character: lower case, 半角 letters / digits, カタカナ. */
    private static function comparable(string $text): string
    {
        return mb_strtolower(mb_convert_kana($text, 'asC'));
    }

    /** @return list<string> */
    private static function chars(string $text): array
    {
        return mb_str_split($text);
    }
}
