<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Tables;

use Filament\Tables\Table;

/**
 * The link of every table cell to its record (docs/performance.md, measured 2026-11-18). Filament writes each cell as
 * `<a href … wire:navigate.hover>` (Filament\Support\generate_href_html), and Livewire makes every such link an Alpine
 * root of its own that prefetches the record page after 60 ms of hover:
 *
 * - a 100-row list has ~2,300 of them: they took ~280 ms of the ~770 ms Livewire / Alpine start-up of the page;
 * - moving the mouse over 20 rows sent 20 full record pages to the server (110–280 ms, 20–57 queries each), which on a
 *   small server queue up before the user's real click.
 *
 * Here the cell is a plain link — new tab, middle click, the address on hover all keep working — marked
 * `data-sfk-navigate` where Filament opened it in place (SPA, its URL exceptions already applied); one click listener
 * for the whole page (core::filament.table-links-script) opens it with Alpine.navigate(), as wire:navigate did. No
 * hover prefetch for rows.
 *
 * Since Filament 5.12 a table is written in PHP (no Blade view to swap calls in), so every table is made as
 * `RecordLinkTable` (bound in the container, register()), which rewrites the links of its HTML. A cell that Filament
 * draws again on its own (a column re-rendered after an inline state update) keeps the stock link, which still works.
 * PartnerResourceTest notices when a Filament update writes the links differently.
 */
final class RecordLink
{
    /** How generate_href_html() writes a link the panel opens in place with hover prefetch. */
    private const PREFETCHED = '/(<a\s+href="[^"]*") wire:navigate\.hover(?=[\s>])/';

    public static function register(): void
    {
        app()->bind(Table::class, static fn ($app, array $parameters): RecordLinkTable => new RecordLinkTable($parameters['livewire']));
    }

    /** The table's HTML with its prefetching links made plain `data-sfk-navigate` links. */
    public static function plain(string $html): string
    {
        if (! str_contains($html, 'wire:navigate.hover')) {
            return $html;
        }

        return (string) preg_replace(self::PREFETCHED, '$1 data-sfk-navigate', $html);
    }
}
