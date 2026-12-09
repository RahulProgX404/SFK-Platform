<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Records;

use Closure;
use Filament\Actions\Action;

/**
 * Actions one module adds to the record page of another module's app, where the owning module cannot depend on it —
 * the counterpart of RecordTabs for buttons (e.g. 取引先ポータル's アカウントを追加 / パスワード再設定 / ロック解除 in its tab
 * on a 01. 取引先マスタ record). A module registers them in its service provider for a page key; its tab view opens them
 * with `mountAction('name', {…})` and the page resolves them by name (they are not drawn in the page's head). Each
 * action says itself who may use it (`visible()`, which Filament checks before it opens) and checks it again in
 * `action()`.
 */
final class RecordActions
{
    /** @var array<string, list<Closure(): list<Action>>> */
    private array $actions = [];

    /** @param  Closure(): list<Action>  $make */
    public function add(string $page, Closure $make): void
    {
        $this->actions[$page][] = $make;
    }

    /** The action of the page with this name (null = none). */
    public function find(string $page, string $name): ?Action
    {
        foreach ($this->actions[$page] ?? [] as $make) {
            foreach ($make() as $action) {
                if ($action->getName() === $name) {
                    return $action;
                }
            }
        }

        return null;
    }
}
