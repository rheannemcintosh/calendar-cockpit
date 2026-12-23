<?php

use App\Mcp\Servers\CalendarCockpitServer;
use App\Mcp\Tools\AddCalendarItem;
use App\Mcp\Tools\ChangeCalendarItem;
use App\Mcp\Tools\DeleteCalendarItem;
use App\Mcp\Tools\ListCategoriesAndFlags;
use App\Mcp\Tools\ListDayCalendarItems;
use App\Mcp\Tools\ListMonthCalendarItems;
use App\Mcp\Tools\ListWeekCalendarItems;
use App\Models\User;

test('the server offers each tool that only reads', function (string $tool) {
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

test('the server offers adding a calendar item, which changes the calendar without replacing anything', function () {
    CalendarCockpitServer::actingAs(User::factory()->create())
        ->tools()
        ->assertRegistered(AddCalendarItem::class);

    expect((new AddCalendarItem)->toArray()['annotations'])
        ->toMatchArray(['destructiveHint' => false])
        ->not->toHaveKeys(['readOnlyHint', 'idempotentHint']);
});

test('the server offers changing and deleting a calendar item, marked so that Claude asks first', function (string $tool) {
    CalendarCockpitServer::actingAs(User::factory()->create())
        ->tools()
        ->assertRegistered($tool);

    expect((new $tool)->toArray()['annotations'])
        ->toMatchArray(['destructiveHint' => true])
        ->not->toHaveKey('readOnlyHint');
})->with([ChangeCalendarItem::class, DeleteCalendarItem::class]);
