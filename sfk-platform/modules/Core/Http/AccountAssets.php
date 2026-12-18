<?php

declare(strict_types=1);

namespace Modules\Core\Http;

/**
 * The look and the scripts of the account pages — login, portal, password change, アカウントの切り替え
 * (core::components.layouts.account) — served as one stylesheet and one script that the browser keeps
 * (GET /core/account.css|js?v=<version>, a year, immutable; caching pass 2026-12-18, docs/performance.md). They were
 * ~70 KB inside every login page and ~60 KB inside every portal page, sent again on every visit.
 *
 * Still written in their Blade views; only the <style> and <script> contents are taken. The script is loaded with
 * defer (it runs once the page is parsed, as the account selector's script did after its markup); the selector stays
 * invisible until it is ready (core::auth.account-picker-styles), so the form without script never flashes.
 * Page-specific bits stay in their page: a few lines of style (login, password) and scripts with values of the request
 * (the portal's keyboard shortcut).
 */
final class AccountAssets
{
    /** Views rendered into the assets, in this order. */
    private const VIEWS = ['core::auth.account-layout-styles', 'core::filament.ui', 'core::auth.account-picker-styles',
        'core::portal-styles', 'core::auth.account-history-script', 'core::auth.account-picker-script'];

    /** @var array{css: string, js: string, version: string}|null */
    private static ?array $bundle = null;

    /** @return array{css: string, js: string, version: string} */
    public static function bundle(): array
    {
        return self::$bundle ??= ViewAssetBundle::get('account-assets', self::VIEWS, self::VIEWS);
    }

    /** For the account layout's <head>: the stylesheet and the (deferred) script. */
    public static function headTags(): string
    {
        $version = self::bundle()['version'];

        return '<link rel="stylesheet" href="'.e(route('core.account.asset', ['type' => 'css', 'v' => $version])).'">'
            .'<script src="'.e(route('core.account.asset', ['type' => 'js', 'v' => $version])).'" defer></script>';
    }

    public static function forget(): void
    {
        self::$bundle = null;
    }
}
