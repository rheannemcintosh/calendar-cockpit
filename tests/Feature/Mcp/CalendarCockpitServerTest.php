<?php

use App\Mcp\Servers\CalendarCockpitServer;
use App\Mcp\Tools\ListCategoriesAndFlags;
use App\Mcp\Tools\ListDayCalendarItems;
use App\Mcp\Tools\ListMonthCalendarItems;
use App\Mcp\Tools\ListWeekCalendarItems;
use App\Models\User;

test('the server offers each tool, which only reads', function (string $tool) {
    CalendarCockpitServer::actingAs(User::factory()->create())
        ->tools()
        ->assertRegistered($tool);

    expect((new $tool)->toArray()['annotations'])
        ->toMatchArray(['readOnlyHint' => true, 'idempotentHint' => true]);
})->with([
    ListDayCalendarItems::class,
    ListWeekCalendarItems::class,
    ListMonthCalendarItems::class,
    ListCategoriesAndFlags::class,
]);
