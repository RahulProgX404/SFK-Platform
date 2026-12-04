<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Auth;

use Normalizer;

/**
 * ログインID of an employee account (login.md, 2026-12-03): the part of the registered e-mail address before the @ —
 * the name staff already sign in with (「tomy」, 「00011」 of the employees taken over from 旧システム), lower case. It is
 * what the employee login form submits with the password and what browser password managers save as the user name; it
 * only names the account, the password proves it. 社員番号 is empty for every account (2026-12), so it could not be the
 * login. Unique among the accounts that sign in on the employee login (all but スーパー管理者; ユーザー管理 refuses a
 * second one, Core `LoginDirectory::isTaken()`).
 */
final class LoginId
{
    /** Longest local part of an e-mail address (RFC 5321). */
    public const MAX_LENGTH = 64;

    /** ログインID of an e-mail address: its local part, lower case ('' when there is no @). */
    public static function fromEmail(string $email): string
    {
        $at = strrpos($email, '@');

        return $at === false ? '' : mb_strtolower(trim(substr($email, 0, $at)), 'UTF-8');
    }

    /** A typed / submitted ログインID as compared: trimmed, NFKC (全角 → 半角), lower case. */
    public static function normalize(string $value): string
    {
        $normalized = Normalizer::normalize(trim($value), Normalizer::FORM_KC);

        return mb_strtolower(trim($normalized === false ? $value : $normalized), 'UTF-8');
    }

    /** Whether a submitted value can be a ログインID at all: never an e-mail address (that is the スーパー管理者's login). */
    public static function isValid(string $value): bool
    {
        return $value !== '' && mb_strlen($value, 'UTF-8') <= self::MAX_LENGTH && preg_match('/[@\s]/u', $value) !== 1;
    }
}
