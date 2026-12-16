<?php

declare(strict_types=1);

namespace Modules\Core\Livewire;

use Closure;
use Livewire\ComponentHook;

/**
 * Closing a dialog (キャンセル, ×, Esc) changes nothing on the page: the browser has already closed it, the server only
 * forgets the action. Without this Filament drew the whole page again on every close — on a 受注 list the table, its
 * count and the summary cards, 11 queries and 2.6 s (measured 2026-12-16) — and the next click waited behind it.
 * Only the client's own unmountAction call is quiet, and only when no dialog is left open; an action that ran
 * (callMountedAction) still redraws the page.
 */
final class QuietModalClose extends ComponentHook
{
    /**
     * @param  mixed  $params
     * @param  mixed  $returnEarly
     * @param  mixed  $metadata
     * @param  mixed  $componentContext
     */
    public function call(string $method, $params, $returnEarly, $metadata = null, $componentContext = null): ?Closure
    {
        if ($method !== 'unmountAction') {
            return null;
        }

        return function (): void {
            $component = $this->component;
            if (property_exists($component, 'mountedActions') && $component->mountedActions === []) {
                $component->skipRender();
            }
        };
    }
}
