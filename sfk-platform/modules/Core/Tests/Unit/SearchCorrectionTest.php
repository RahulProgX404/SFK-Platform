<?php

/*
 * No results (user 2026-12-16): a search that found nothing is shown for its corrected words — "Showing results for
 * headphones. Search hedphones instead?" — when a value of the list is close enough (Core SearchCorrection).
 */

use Modules\Core\Domain\Search\SearchCorrection;

it('fixes a typo to the closest value the list can show', function (string $typed, array $values, ?string $fixed) {
    expect(SearchCorrection::correct($typed, $values))->toBe($fixed);
})->with([
    'one letter missing' => ['hedphones', ['Headphones', 'Speakers'], 'Headphones'],
    'one letter wrong, inside a longer value' => ['envelpoe', ['kraft envelope 120'], 'envelope'],
    'kanji typo' => ['角2封筒白', ['角2封筒 白', '長3封筒'], '角2封筒 白'],
    'katakana for hiragana is no typo' => ['ふうとう', ['フウトウ'], null],
    'found as typed' => ['封筒', ['長3封筒'], null],
    'too far from everything' => ['xyz', ['Headphones'], null],
    'numbers are never guessed' => ['12345', ['12346'], null],
    'one character is too short to guess' => ['a', ['b'], null],
    'nothing to compare with' => ['hedphones', [], null],
]);

it('keeps the words that were found and fixes only the misspelled one', function () {
    expect(SearchCorrection::correct('白石 hedphones', ['白石商事', 'Headphones']))->toBe('白石 Headphones');
});
