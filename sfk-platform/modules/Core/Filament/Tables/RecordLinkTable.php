<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Tables;

use Filament\Tables\Table;

/** Every Filament table of the system: its record links without a hover prefetch each (RecordLink). */
class RecordLinkTable extends Table
{
    public function toEmbeddedHtml(): string
    {
        return RecordLink::plain(parent::toEmbeddedHtml());
    }
}
