<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Web;

/**
 * A link that leads to a page — and can never run anything (security review 2026-12-17, S-01): a path of this system
 * (`/erp/orders/5`, never `//host` or `/\host`, which browsers read as another site) or an `http(s)://` address.
 * Every other scheme (`javascript:`, `data:`, `vbscript:` …) is refused, also hidden behind letter case, spaces or
 * control characters, which browsers drop before they read the scheme.
 */
final class PageLink
{
    /** The link as given when it is one, else null. */
    public static function safe(?string $url): ?string
    {
        if ($url === null || $url === '' || preg_match('/[\x00-\x1F\x7F]/', $url) === 1 || preg_match('/[ \\\\]/', self::headOf($url)) === 1) {
            return null;
        }

        if (str_starts_with($url, '/')) {
            return str_starts_with($url, '//') ? null : $url;
        }

        return preg_match('#^https?://[^/?\#]#i', $url) === 1 ? $url : null;
    }

    /** A link of this system only: a path, or an http(s) address on one of the given hosts (lower case). */
    public static function local(?string $url, string ...$hosts): ?string
    {
        $url = self::safe($url);
        if ($url === null || str_starts_with($url, '/')) {
            return $url;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && in_array(strtolower($host), array_map('strtolower', $hosts), true) ? $url : null;
    }

    /**
     * The part of a link before its query: no space or backslash belongs there (a backslash turns `/\host` into another
     * site; a leading space hides a scheme). Spaces in a query stay allowed; control characters nowhere.
     */
    private static function headOf(string $url): string
    {
        $end = strcspn($url, '?#');

        return substr($url, 0, $end);
    }
}
