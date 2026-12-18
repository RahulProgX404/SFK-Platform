<?php

declare(strict_types=1);

namespace Modules\Core\Http;

use Illuminate\Support\Facades\Vite;

/**
 * The nonce of the page's own scripts (security review 2026-12-17, R-2): the Content-Security-Policy runs only the
 * inline scripts that carry the nonce of their response — a script that reaches a page through data (an XSS) has none.
 *
 * - One fresh value per request (`generate()`, called by SecurityHeaders before the page is drawn), kept by Laravel's
 *   Vite, which Livewire (its scripts, its config, SPA navigation) and Filament (`@filamentScripts`) read already.
 * - Every literal `<script>` tag written in a Blade template gets it when the template is compiled (`addToScripts()`,
 *   a Blade precompiler): templates are code, never data, so only the system's own scripts carry it — values echoed
 *   into a page are escaped or come from `{!! !!}`, which the precompiler never sees. Script tags built in PHP strings
 *   add `attribute()` themselves (e.g. AppSidebarState).
 * - Inline event handlers (`onclick="…"`) and `javascript:` links no longer run: use a listener in a script.
 * Alpine / Livewire expressions (`x-on`, `wire:click`, `@script`) are evaluated by Alpine and still need 'unsafe-eval'.
 */
final class CspNonce
{
    /** A `<script` opening tag that has no nonce yet (`<script>`, `<script type="…">`, `<script data-…>`). */
    private const SCRIPT_TAG = '/<script\b(?![^>]*\bnonce\b)(?=[\s>])/i';

    public static function generate(): string
    {
        return Vite::useCspNonce();
    }

    /** The nonce of this request ('' outside a request, e.g. a view rendered by a command). */
    public static function value(): string
    {
        return (string) Vite::cspNonce();
    }

    /** ` nonce="…"` for a script tag built in PHP. */
    public static function attribute(): string
    {
        return ' nonce="'.e(self::value()).'"';
    }

    /** Blade precompiler: the nonce on every `<script>` tag of a template. */
    public static function addToScripts(string $template): string
    {
        if (stripos($template, '<script') === false) {
            return $template;
        }

        return (string) preg_replace(self::SCRIPT_TAG, '<script nonce="{{ \\'.self::class.'::value() }}"', $template);
    }
}
