<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Http\Controllers;

use Illuminate\Http\Response;

/**
 * The portal's stylesheet and script (Resources/assets): the same for everyone, versioned by their contents
 * (?v=, PortalAssetController::url) and kept by the browser for a year — no session, no database.
 */
final class PortalAssetController
{
    public function css(): Response
    {
        return self::serve('portal.css', 'text/css; charset=UTF-8');
    }

    public function js(): Response
    {
        return self::serve('portal.js', 'text/javascript; charset=UTF-8');
    }

    public static function url(string $file): string
    {
        return route($file === 'portal.css' ? 'partner.assets.css' : 'partner.assets.js', ['v' => self::version($file)]);
    }

    private static function path(string $file): string
    {
        return dirname(__DIR__, 2).'/Resources/assets/'.$file;
    }

    private static function version(string $file): string
    {
        return substr(md5((string) @filemtime(self::path($file)).'|'.(string) @filesize(self::path($file))), 0, 10);
    }

    private static function serve(string $file, string $type): Response
    {
        $contents = (string) file_get_contents(self::path($file));

        return response($contents, 200, [
            'Content-Type' => $type,
            'Cache-Control' => request()->has('v') ? 'public, max-age=31536000, immutable' : 'no-cache',
        ]);
    }
}
