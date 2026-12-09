<?php

use App\Modules\ModuleManager;

it('registers the partner-portal module', function () {
    expect(app(ModuleManager::class)->isEnabled('partner-portal'))->toBeTrue();
});
