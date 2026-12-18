<?php

declare(strict_types=1);

namespace Modules\Core\Http;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

/**
 * The states of every screen (user 2026-12-16): Core Resources/assets/states.js and states.css — error box, offline,
 * slow network, skeletons, busy buttons, session warning and drafts, validation focus, empty states — one component for
 * the dashboards (BasePanelProvider), the login pages (core::components.layouts.account) and the 取引先ポータル. With them the
 * motion of every screen (motion.js / motion.css, user 2026-12-18: button press, rolling numbers, drag to reorder, the
 * drawn ✓ of a success — every timing in motion.js).
 * Served at /core/states.{js,css}?v=<content hash> (kept a year); the page tells the script its settings in
 * <meta name="sfk-states">: the signed-in person's draft key (a keyed hash, never the id or a name), the session
 * lifetime and the URLs it calls. No database: the signed-in user is already known.
 */
final class StateAssets
{
    private const DIRECTORY = __DIR__.'/../Resources/assets/';

    /** @var array<string, string> file => version (once per process) */
    private static array $versions = [];

    public static function path(string $file): string
    {
        return self::DIRECTORY.$file;
    }

    public static function version(string $file): string
    {
        return self::$versions[$file] ??= substr(md5((string) @file_get_contents(self::path($file)) /* a missing file only changes the version */), 0, 12);
    }

    public static function url(string $file): string
    {
        return route('core.states.asset', ['file' => $file, 'v' => self::version($file)]);
    }

    /** The settings meta, the stylesheet and the script (for the end of <head>; the script registers before Livewire starts). */
    public static function headTags(): string
    {
        return '<meta name="sfk-states" content="'.e((string) json_encode(self::settings(), JSON_UNESCAPED_SLASHES)).'">'
            .'<link rel="stylesheet" href="'.e(self::url('states.css')).'">'
            .'<link rel="stylesheet" href="'.e(self::url('motion.css')).'">'
            .'<script src="'.e(self::url('states.js')).'"></script>'
            .'<script src="'.e(self::url('motion.js')).'"></script>';
    }

    /** @return array{user: string|null, lifetime: int|null, keepAlive: string, accessRequest: string|null, home: string, serviceWorker: string} */
    public static function settings(): array
    {
        $partnerSide = request()->is('partner', 'partner/*');
        $guard = $partnerSide ? 'partner' : 'web';
        $id = null;
        try {
            $id = Auth::guard($guard)->id();
        } catch (InvalidArgumentException) {
            // a guard this installation does not have
        }

        return [
            'user' => $id !== null ? substr(hash_hmac('sha256', $guard.':'.$id, (string) config('app.key')), 0, 20) : null,
            'lifetime' => $id !== null ? (int) config('session.lifetime') : null,
            'keepAlive' => route('core.session.keep-alive'),
            'accessRequest' => $id !== null && ! $partnerSide && Route::has('core.access-request') ? route('core.access-request') : null,
            'home' => url($partnerSide ? '/partner' : '/portal'),
            'serviceWorker' => asset('sfk-sw.js'),
        ];
    }
}
