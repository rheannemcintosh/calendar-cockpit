<?php

use App\Mcp\Servers\CalendarCockpitServer;
use App\Mcp\Tools\ListMonthCalendarItems;
use App\Models\CalendarItem;
use App\Models\User;

// Pin now to midday on Tuesday 20 October 2026, UTC.
beforeEach(fn () => $this->travelTo('2026-10-20 12:00:00'));

test('it lists the calendar items from the 1st to the last day, in start order', function () {
    $user = User::factory()->create();
    CalendarItem::factory()->for($user)->allDay('2026-11-30')->create(['title' => 'Last day']);
    CalendarItem::factory()->for($user)->between('2026-11-01 00:00', '2026-11-01 01:00')->create(['title' => 'First day']);
    CalendarItem::factory()->for($user)->allDay('2026-10-31')->create(['title' => 'The day before']);
    CalendarItem::factory()->for($user)->allDay('2026-12-01')->create(['title' => 'The day after']);

    CalendarCockpitServer::actingAs($user)
        ->tool(ListMonthCalendarItems::class, ['month' => '2026-11'])
        ->assertOk()
        ->assertStructuredContentPath('month', '2026-11')
        ->assertStructuredContentCount(2, 'calendarItems')
        ->assertStructuredContentPath('calendarItems.0.title', 'First day')
        ->assertStructuredContentPath('calendarItems.1.title', 'Last day');
});

test('it gives each calendar item\'s firmness, flags, location and time around it', function () {
    $user = User::factory()->create();
    $calendarItem = CalendarItem::factory()->for($user)
        ->between('2026-10-21 14:00', '2026-10-21 15:00')
        ->idea()
        ->withTimeAround(30, 15)
        ->create(['location_name' => 'Smile Dental', 'location_address' => '1 High Street', 'location_latitude' => 51.5, 'location_longitude' => -0.12]);
    $calendarItem->flags()->attach($user->flags()->where('name', 'Important')->sole());

    CalendarCockpitServer::actingAs($user)
        ->tool(ListMonthCalendarItems::class)
        ->assertOk()
        ->assertStructuredContentPath('calendarItems.0.firmness', 'Idea')
        ->assertStructuredContentPath('calendarItems.0.flags', ['Important'])
        ->assertStructuredContentPath('calendarItems.0.location', ['name' => 'Smile Dental', 'address' => '1 High Street'])
        ->assertStructuredContentPath('calendarItems.0.minutesBefore', 30)
        ->assertStructuredContentPath('calendarItems.0.minutesAfter', 15);
});

test('it lists this month in the user\'s timezone when no month is given', function () {
    // Midday UTC on 31 October is already 1 November in Auckland.
    $this->travelTo('2026-10-31 12:00:00');

    CalendarCockpitServer::actingAs(User::factory()->create(['timezone' => 'Pacific/Auckland']))
        ->tool(ListMonthCalendarItems::class)
        ->assertOk()
        ->assertStructuredContentPath('month', '2026-11')
        ->assertStructuredContentPath('calendarItems', []);
});

test('a short month is not mistaken for the next one late in a long month', function () {
    $this->travelTo('2026-10-31 12:00:00');

    CalendarCockpitServer::actingAs(User::factory()->create())
        ->tool(ListMonthCalendarItems::class, ['month' => '2027-02'])
        ->assertOk()
        ->assertStructuredContentPath('month', '2027-02');
});

test('it never lists another user\'s calendar items', function () {
    CalendarItem::factory()->for(User::factory())->between('2026-10-21 09:00', '2026-10-21 10:00')->create();

    CalendarCockpitServer::actingAs(User::factory()->create())
        ->tool(ListMonthCalendarItems::class)
        ->assertOk()
        ->assertStructuredContentPath('calendarItems', []);
});

test('a month that is not a real month is refused', function (string $month) {
    CalendarCockpitServer::actingAs(User::factory()->create())
        ->tool(ListMonthCalendarItems::class, ['month' => $month])
        ->assertHasErrors(['The month must be a real month, written as YYYY-MM.']);
})->with(['2026-13', '2026-10-01', 'October']);
