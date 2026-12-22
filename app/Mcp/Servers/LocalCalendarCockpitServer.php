<?php

namespace App\Mcp\Servers;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * The Calendar Cockpit server run over stdio on a developer's own machine,
 * acting as the user whose email is in MCP_LOCAL_USER_EMAIL, since there is
 * no one signed in when a local server starts.
 */
class LocalCalendarCockpitServer extends CalendarCockpitServer
{
    protected function boot(): void
    {
        Auth::setUser(User::where('email', config()->string('services.mcp.local_user_email'))->firstOrFail());
    }
}
