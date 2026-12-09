<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Filament;

use App\Modules\Filament\ModulePlugin;

/**
 * Adds this module's Filament Resources/, Pages/ and Widgets/ to the "erp" panel.
 */
final class PartnerPortalPlugin extends ModulePlugin
{
    public function getId(): string
    {
        return 'partner-portal';
    }
}
