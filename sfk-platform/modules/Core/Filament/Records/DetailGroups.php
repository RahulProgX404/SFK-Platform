<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Records;

use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;

/**
 * The record page of an app read as lists (user 2026-12-10, after their receipt-like sample: 「詳細」 readable in a
 * second; core::filament.detail-styles): each record card's flat run of group headings and legacy rows is cut into one
 * block per heading — the heading with the rows under it (headings straight after one another stay together, e.g. two
 * notes) — so the page can draw every block as a 「label | value」 list and set the blocks side by side. Only the
 * grouping changes: every entry, its order and its access rights stay as the layout built them (forms keep the legacy
 * rows; the print view is left alone).
 */
final class DetailGroups
{
    public const CLASS_NAME = 'sfk-detail-group';

    /** Headings of the layouts: RecordSections' string rows, OrderLayout's 'label:' and its 製 袋・製 本 head. */
    private const HEADINGS = ['kt-record-label', 'sfk-order-label', 'sfk-order-bag-head'];

    /** @param  array<mixed>  $components */
    public static function apply(array $components): void
    {
        foreach ($components as $component) {
            if (! $component instanceof Component) {
                continue;
            }

            $children = $component->getDefaultChildComponents();
            if (! is_array($children) || $children === []) {
                continue;
            }

            if ($component instanceof Section && self::hasClass($component, 'kt-record')) {
                $component->schema(self::blocks($children));

                continue;
            }

            self::apply($children);
        }
    }

    /**
     * @param  array<mixed>  $children
     * @return list<Component>
     */
    public static function blocks(array $children): array
    {
        $blocks = [];
        $current = [];
        // the block so far has only headings: a heading after it belongs to it
        $headingsOnly = false;

        foreach ($children as $child) {
            $heading = $child instanceof Component && self::isHeading($child);
            if ($heading && $current !== [] && ! $headingsOnly) {
                $blocks[] = $current;
                $current = [];
            }

            $headingsOnly = $heading && ($current === [] || $headingsOnly);
            $current[] = $child;
        }

        if ($current !== []) {
            $blocks[] = $current;
        }

        return array_map(
            fn (array $block): Component => Group::make($block)->extraAttributes(['class' => self::CLASS_NAME])->columnSpanFull(),
            $blocks,
        );
    }

    private static function isHeading(Component $component): bool
    {
        foreach (self::HEADINGS as $class) {
            if (self::hasClass($component, $class)) {
                return true;
            }
        }

        return false;
    }

    private static function hasClass(Component $component, string $class): bool
    {
        $classes = $component->getExtraAttributes()['class'] ?? '';

        return is_string($classes) && in_array($class, preg_split('/\s+/', trim($classes)) ?: [], true);
    }
}
