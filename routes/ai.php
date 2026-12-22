<?php

use App\Mcp\Servers\CalendarCockpitServer;
use App\Mcp\Servers\LocalCalendarCockpitServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

// The paths here that an MCP client calls itself are left out of Azure's sign-in on
// the live site, so a new or renamed one also needs changing in
// deploy/azure-easyauth-setup.sh.
Mcp::web('mcp', CalendarCockpitServer::class)->middleware('auth:api');

// How a client finds out where to sign in, and registers itself. Anyone can reach
// these, so they are throttled.
Route::middleware('throttle:30,1')->group(fn () => Mcp::oauthRoutes());

// For trying the server on your own machine, acting as MCP_LOCAL_USER_EMAIL:
// php artisan mcp:start calendar-cockpit, or php artisan mcp:inspector calendar-cockpit.
if (app()->environment('local')) {
    Mcp::local('calendar-cockpit', LocalCalendarCockpitServer::class);
}
