<?php

use App\Mcp\Servers\LocalCalendarCockpitServer;
use Laravel\Mcp\Facades\Mcp;

// For trying the server on your own machine, acting as MCP_LOCAL_USER_EMAIL:
// php artisan mcp:start calendar-cockpit, or php artisan mcp:inspector calendar-cockpit.
// Reaching it over the web, signed in, comes with OAuth.
if (app()->environment('local')) {
    Mcp::local('calendar-cockpit', LocalCalendarCockpitServer::class);
}
