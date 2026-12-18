<?php

declare(strict_types=1);

namespace Modules\Core\Http;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;

/**
 * Styles and scripts written in Blade views (<style> / <script>), put together into one stylesheet and one script that
 * the browser keeps (served with the version in the URL: a year, immutable). Built once per change of the source views
 * (their paths and change times), then kept in the cache store; the version follows the content.
 * Used by the panels' theme (Core ThemeAssets) and the account pages (Core AccountAssets).
 */
final class ViewAssetBundle
{
    /**
     * @param  list<string>  $views  rendered, in this order
     * @param  list<string>  $sources  whose changes make a new bundle: $views and the views they include
     * @return array{css: string, js: string, version: string}
     */
    public static function get(string $name, array $views, array $sources): array
    {
        return Cache::remember('core:'.$name.':'.self::fingerprint($sources), now()->addDay(), fn (): array => self::build($views, $sources));
    }

    /**
     * @param  list<string>  $views
     * @param  list<string>  $sources
     * @return array{css: string, js: string, version: string}
     */
    private static function build(array $views, array $sources): array
    {
        // compiled afresh: where Blade does not check its compiled views (VIEW_CHECK_CACHE_TIMESTAMPS=false) a stale
        // one would otherwise be kept under the new version
        $finder = view()->getFinder();
        foreach ($sources as $view) {
            Blade::compile($finder->find($view));
        }

        $html = implode("\n", array_map(fn (string $view): string => view($view)->render(), $views));

        preg_match_all('#<style[^>]*>(.*?)</style>#s', $html, $styles);
        preg_match_all('#<script[^>]*>(.*?)</script>#s', $html, $scripts);
        $css = trim(implode("\n", $styles[1]));
        $js = trim(implode(";\n", $scripts[1]));

        return ['css' => $css, 'js' => $js, 'version' => substr(md5($css."\0".$js), 0, 12)];
    }

    /** @param  list<string>  $sources  paths and change times of the source views */
    private static function fingerprint(array $sources): string
    {
        $finder = view()->getFinder();
        $parts = [];
        foreach ($sources as $view) {
            $path = $finder->find($view);
            $parts[] = $path.':'.(int) @filemtime($path); // a missing file only changes the version
        }

        return md5(implode('|', $parts));
    }
}
