<?php

declare(strict_types=1);

namespace Modules\Settings\Filament\Concerns;

use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Resources\Resource;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use UnitEnum;

/**
 * The frame of the 共通管理 screens, the same as the dashboards' (user 2026-12-10: like 白石封筒 — sidebar, breadcrumb,
 * spacing, width): the breadcrumb home › group › screen › record with the page's actions on the right
 * (core::filament.settings-header), the whole width of the content area, and the app screens' spacing and white surface
 * (`sfk-app-page`, `sfk-app-page-<kind>` — lists like the app lists, record screens like the app records).
 */
trait HasCommonChrome
{
    /** list | view | create | edit | page (a screen of its own: no list / record styling) */
    abstract public function commonPageKind(): string;

    public function getHeader(): View
    {
        $resource = $this instanceof ResourcePage ? $this->commonResource($this) : null;
        $group = $resource !== null ? $resource::getNavigationGroup() : static::getNavigationGroup();
        $group = match (true) {
            $group instanceof BackedEnum => (string) $group->value,
            $group instanceof UnitEnum => $group->name,
            default => $group,
        };
        $sectionLabel = $resource !== null ? $resource::getNavigationLabel() : (string) $this->getTitle();
        $recordTitle = $this->commonRecordTitle();
        // the screen's name as the breadcrumb shows it (a record's screen: the section, then the record)
        $shown = filled($recordTitle) ? $sectionLabel : (string) $this->getTitle();

        return view('core::filament.settings-header', [
            'page' => $this,
            'title' => $this->getTitle(),
            'homeUrl' => Filament::getCurrentPanel()?->getUrl() ?? url('/'),
            // a group named like its screen (ユーザー管理 › ユーザー管理) once
            'group' => $group === $shown ? null : $group,
            'sectionLabel' => $sectionLabel,
            'sectionUrl' => $resource !== null ? $resource::getUrl('index') : static::getUrl(),
            'recordTitle' => $recordTitle,
        ]);
    }

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    /** @return array<string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'sfk-app-page', 'sfk-common-page', 'sfk-app-page-'.$this->commonPageKind()];
    }

    /** The last breadcrumb: on a resource's screen other than its list, the page's title (the record, 登録), else none. */
    protected function commonRecordTitle(): ?string
    {
        return $this instanceof ResourcePage && $this->commonPageKind() !== 'list' ? (string) $this->getTitle() : null;
    }

    /** @return class-string<\Filament\Resources\Resource> */
    private function commonResource(ResourcePage $page): string
    {
        return $page::getResource();
    }
}
