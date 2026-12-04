<?php

declare(strict_types=1);

namespace Modules\Core\Application\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Modules\Core\Access\UserType;
use Modules\Core\Application\Cache\ReferenceCache;
use Modules\Core\Application\Search\SearchQuery;
use Modules\Core\Domain\Auth\LoginId;
use Modules\Core\Domain\People\EmploymentStatus;
use Modules\Core\Domain\Search\SearchText;

/**
 * The accounts of the employee login (login.md, 2026-12-03): select your account → password → ログイン. Lists and
 * searches the accounts that may sign in there — 管理者 and 従業員 whose 在籍状況 lets them sign in (スーパー管理者 sign
 * in with their e-mail address on their own form, never here) — and finds the one a ログインID names when a password
 * is checked.
 *
 * The list is shown before anyone signs in, so it carries only what picks an account: 氏名, フリガナ, 社員番号 (else
 * 作業員コード) and the ログインID (the e-mail address's local part) — never the address, the user id, rights or
 * anything else. It is read through the ReferenceCache (every save of a user bumps it), so searching costs no
 * database query; the search runs in PHP over ~50 accounts with the folding of the list search (SearchText: 全角 / 半角,
 * case, カタカナ / ひらがな, romaji → kana). The password check reads the account afresh from the database
 * (resolve()): the cached list never decides who signs in.
 */
final class LoginDirectory
{
    /** Accounts per page of the list / search results. */
    public const PAGE_SIZE = 30;

    /** At most this many accounts of the browser's own history are looked up at once. */
    public const MAX_KNOWN = 10;

    /** Longest search text taken. */
    public const MAX_QUERY = 64;

    /** At most this many words of a search are compared. */
    private const MAX_WORDS = 5;

    /** A hash checked when no account matches, so a wrong ログインID takes as long as a wrong password. */
    private static ?string $dummyHash = null;

    /**
     * The accounts of the browser's history that may still sign in (in the order given, the others left out) and one
     * page of the other accounts matching the search (all of them, by reading, when it is empty).
     *
     * @param  list<string>  $known  ログインIDs of the browser's own history (untrusted hints)
     * @return array{known: list<array<string, string>>, results: list<array<string, string>>, next: int|null}
     */
    public static function search(string $query, array $known = [], int $offset = 0): array
    {
        $entries = self::entries();
        $words = self::words($query);

        $knownIds = [];
        foreach (array_slice($known, 0, self::MAX_KNOWN) as $id) {
            $id = LoginId::normalize($id);
            if (LoginId::isValid($id) && isset($entries[$id])) {
                $knownIds[$id] = true;
            }
        }

        $knownMatches = [];
        foreach (array_keys($knownIds) as $id) {
            if (self::rank($entries[$id], $words) !== null) {
                $knownMatches[] = self::visible($entries[$id]);
            }
        }

        $matches = [];
        foreach ($entries as $id => $entry) {
            if (! isset($knownIds[$id]) && ($rank = self::rank($entry, $words)) !== null) {
                $matches[] = [$rank, $entry];
            }
        }
        // closest match first (the whole ID / name, then a start, then anywhere), then by reading (the list's order)
        usort($matches, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        $offset = max(0, $offset);
        $page = array_slice($matches, $offset, self::PAGE_SIZE);

        return [
            'known' => $knownMatches,
            'results' => array_map(fn (array $match): array => self::visible($match[1]), $page),
            'next' => $offset + self::PAGE_SIZE < count($matches) ? $offset + self::PAGE_SIZE : null,
        ];
    }

    /**
     * The account a ログインID names, read from the database: 管理者 or 従業員 (never スーパー管理者), exactly one. Its
     * 在籍状況 is checked by the caller after the password (as before: whether an account exists is never told).
     */
    public static function resolve(string $loginId): ?User
    {
        $loginId = LoginId::normalize($loginId);
        if (! LoginId::isValid($loginId)) {
            return null;
        }

        $users = User::query()
            ->whereIn('user_type', [UserType::Admin->value, UserType::Employee->value])
            ->whereRaw("LOWER(email) LIKE ? ESCAPE '!'", [SearchQuery::escapeLike($loginId).'@%'])
            ->limit(3)
            ->get()
            ->filter(fn (User $user): bool => LoginId::fromEmail($user->email) === $loginId);

        // two accounts with the same ログインID (only possible in data older than the rule) sign in by neither
        return $users->count() === 1 ? $users->first() : null;
    }

    /**
     * The password check of an account (null = none matched), with the same work when there is none.
     *
     * @return bool whether the password is the account's
     */
    public static function checkPassword(?User $user, string $password): bool
    {
        if ($user === null) {
            Hash::check($password, self::$dummyHash ??= Hash::make('sfk-login-directory'));

            return false;
        }

        return Hash::check($password, $user->getAuthPassword());
    }

    /**
     * Whether another account of the employee login already has the ログインID of this e-mail address (ユーザー管理
     * refuses it: two accounts with one ログインID could not sign in). スーパー管理者 are not on the employee login.
     */
    public static function isTaken(string $email, ?int $ignoreUserId = null, ?UserType $type = null): bool
    {
        if ($type === UserType::SuperAdmin) {
            return false;
        }

        $loginId = LoginId::fromEmail($email);
        if ($loginId === '') {
            return false;
        }

        return User::query()
            ->whereIn('user_type', [UserType::Admin->value, UserType::Employee->value])
            ->when($ignoreUserId !== null, fn ($query) => $query->whereKeyNot($ignoreUserId))
            ->whereRaw("LOWER(email) LIKE ? ESCAPE '!'", [SearchQuery::escapeLike($loginId).'@%'])
            ->pluck('email')
            ->contains(fn (string $other): bool => LoginId::fromEmail($other) === $loginId);
    }

    /**
     * Every account of the employee login by ログインID, in the order of their reading.
     *
     * @return array<string, array{id: string, name: string, kana: string, code: string, haystacks: list<string>, sort: string}>
     */
    private static function entries(): array
    {
        return ReferenceCache::remember('login-directory', function (): array {
            $statuses = array_values(array_map(
                fn (EmploymentStatus $status): string => $status->value,
                array_filter(EmploymentStatus::cases(), fn (EmploymentStatus $status): bool => $status->canSignIn()),
            ));

            $rows = User::query()->toBase()
                ->whereIn('user_type', [UserType::Admin->value, UserType::Employee->value])
                ->whereIn('employment_status', $statuses)
                ->get(['name', 'last_name_kana', 'first_name_kana', 'email', 'employee_code', 'worker_code']);

            $entries = [];
            $taken = [];
            foreach ($rows as $row) {
                $id = LoginId::fromEmail((string) $row->email);
                if (! LoginId::isValid($id)) {
                    continue;
                }
                if (isset($taken[$id])) {
                    // the same ログインID twice cannot sign in (resolve()): neither is listed
                    unset($entries[$id]);

                    continue;
                }
                $taken[$id] = true;

                $name = trim((string) $row->name);
                $kana = trim(trim((string) $row->last_name_kana).' '.trim((string) $row->first_name_kana));
                $codes = array_values(array_unique(array_filter([trim((string) $row->employee_code), trim((string) $row->worker_code)])));

                $haystacks = [$id, ...array_map(self::compact(...), $codes), self::compact($name)];
                if ($kana !== '') {
                    $haystacks[] = self::compact($kana);
                }

                $entries[$id] = [
                    'id' => $id,
                    'name' => $name !== '' ? $name : $id,
                    'kana' => $kana,
                    'code' => $codes[0] ?? '',
                    'haystacks' => array_values(array_unique(array_map(fn (string $text): string => SearchText::normalize($text), $haystacks))),
                    'sort' => SearchText::normalize($kana !== '' ? $kana : $name),
                ];
            }

            uasort($entries, fn (array $a, array $b): int => [$a['sort'], $a['name'], $a['id']] <=> [$b['sort'], $b['name'], $b['id']]);

            return $entries;
        });
    }

    /**
     * The searched words, each with the forms it is looked for in (normalized: ひらがな, lower case, 半角英数字).
     *
     * @return list<list<string>>
     */
    private static function words(string $query): array
    {
        $words = array_slice(SearchText::words(mb_substr($query, 0, self::MAX_QUERY, 'UTF-8')), 0, self::MAX_WORDS);

        return array_map(
            fn (string $word): array => array_values(array_unique(array_filter(array_map(
                fn (string $form): string => self::compact(SearchText::normalize($form)),
                SearchText::variants($word),
            )))),
            $words,
        );
    }

    /**
     * How closely an account matches every word (null = a word is not found): 0 the whole ID / name / reading,
     * 1 its start, 2 anywhere in it. An empty search matches every account.
     *
     * @param  array{haystacks: list<string>}  $entry
     * @param  list<list<string>>  $words
     */
    private static function rank(array $entry, array $words): ?int
    {
        $worst = 0;
        foreach ($words as $forms) {
            $best = null;
            foreach ($forms as $form) {
                foreach ($entry['haystacks'] as $haystack) {
                    $position = mb_strpos($haystack, $form, 0, 'UTF-8');
                    if ($position !== false) {
                        $rank = $haystack === $form ? 0 : ($position === 0 ? 1 : 2);
                        $best = $best === null ? $rank : min($best, $rank);
                    }
                }
            }
            if ($best === null) {
                return null;
            }
            $worst = max($worst, $best);
        }

        return $worst;
    }

    /**
     * What the login page may show of an account.
     *
     * @param  array{id: string, name: string, kana: string, code: string}  $entry
     * @return array{id: string, name: string, kana: string, code: string}
     */
    private static function visible(array $entry): array
    {
        return ['id' => $entry['id'], 'name' => $entry['name'], 'kana' => $entry['kana'], 'code' => $entry['code']];
    }

    /** Without spaces (「山田　太郎」 is found by 「山田太郎」 and by 「山田 太郎」). */
    private static function compact(string $text): string
    {
        return (string) preg_replace('/\s+/u', '', $text);
    }
}
