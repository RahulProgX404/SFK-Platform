<?php

declare(strict_types=1);

namespace Modules\Core\Http\Responses;

use Filament\Auth\Http\Responses\Contracts\LogoutResponse;
use Illuminate\Http\RedirectResponse;
use Modules\Core\Application\Auth\DeviceAccounts;

/**
 * Logging out of any dashboard returns to the single login page of the system (/login) and leaves this device: no
 * account stays kept for アカウントの切り替え (DeviceAccounts).
 */
final class LoginPageLogoutResponse implements LogoutResponse
{
    public function toResponse($request): RedirectResponse
    {
        return redirect()->route('login')->withCookie(DeviceAccounts::clear());
    }
}
