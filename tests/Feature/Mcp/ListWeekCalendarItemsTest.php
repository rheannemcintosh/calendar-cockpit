<?php

use App\Mcp\Servers\CalendarCockpitServer;
use App\Mcp\Tools\ListWeekCalendarItems;
use App\Models\CalendarItem;
use App\Models\User;

// Pin now to midday on Tuesday 20 October 2026, UTC.
beforeEach(fn () => $this->travelTo('2026-10-20 12:00:00'));

test('it lists the calendar items from Sunday to Saturday, in start order', function (string $date) {
    $user = User::factory()->create();
    CalendarItem::factory()->for($user)->between('2026-10-24 22:00', '2026-10-24 23:00')->create(['title' => 'Saturday']);
    CalendarItem::factory()->for($user)->between('2026-10-18 00:00', '2026-10-18 01:00')->create(['title' => 'Sunday']);
    CalendarItem::factory()->for($user)->between('2026-10-17 22:00', '2026-10-18 00:00')->create(['title' => 'The Saturday before']);
    CalendarItem::factory()->for($user)->between('2026-10-25 00:00', '2026-10-25 01:00')->create(['title' => 'The Sunday after']);

    CalendarCockpitServer::actingAs($user)
        ->tool(ListWeekCalendarItems::class, ['date' => $date])
        ->assertOk()
        ->assertStructuredContentPath('startDate', '2026-10-18')
        ->assertStructuredContentPath('endDate', '2026-10-24')
        ->assertStructuredContentCount(2, 'calendarItems')
        ->assertStructuredContentPath('calendarItems.0.title', 'Sunday')
        ->assertStructuredContentPath('calendarItems.1.title', 'Saturday');
})->with(['its Sunday' => '2026-10-18', 'midweek' => '2026-10-21', 'its Saturday' => '2026-10-24']);

test('it gives each calendar item\'s firmness, flags, location and time around it', function () {
    $user = User::factory()->create();
    $calendarItem = CalendarItem::factory()->for($user)
        ->between('2026-10-21 14:00', '2026-10-21 15:00')
        ->tentative()
        ->withTimeAround(30, 15)
        ->create(['location_name' => 'Smile Dental', 'location_address' => '1 High Street', 'location_latitude' => 51.5, 'location_longitude' => -0.12]);
    $calendarItem->flags()->attach($user->flags()->where('name', 'Important')->sole());

    CalendarCockpitServer::actingAs($user)
        ->tool(ListWeekCalendarItems::class)
        ->assertOk()
        ->assertStructuredContentPath('calendarItems.0.firmness', 'Tentative')
        ->assertStructuredContentPath('calendarItems.0.flags', ['Important'])
        ->assertStructuredContentPath('calendarItems.0.location', ['name' => 'Smile Dental', 'address' => '1 High Street'])
        ->assertStructuredContentPath('calendarItems.0.minutesBefore', 30)
        ->assertStructuredContentPath('calendarItems.0.minutesAfter', 15);
});

test('it lists this week in the user\'s timezone when no date is given', function () {
    // Midday UTC on Saturday the 24th is already Sunday the 25th in Auckland.
    $this->travelTo('2026-10-24 12:00:00');

    CalendarCockpitServer::actingAs(User::factory()->create(['timezone' => 'Pacific/Auckland']))
        ->tool(ListWeekCalendarItems::class)
        ->assertOk()
        ->assertStructuredContentPath('startDate', '2026-10-25')
        ->assertStructuredContentPath('endDate', '2026-10-31')
        ->assertStructuredContentPath('calendarItems', []);
});

test('it includes calendar items reaching into the week from the one before', function () {
    $user = User::factory()->create();
    CalendarItem::factory()->for($user)->between('2026-10-17 22:00', '2026-10-17 23:30')->withTimeAround(0, 60)->create(['title' => 'Late film']);

    CalendarCockpitServer::actingAs($user)
        ->tool(ListWeekCalendarItems::class)
        ->assertOk()
        ->assertStructuredContentCount(1, 'calendarItems')
        ->assertSee('Late film');
});

test('it never lists another user\'s calendar items', function () {
    CalendarItem::factory()->for(User::factory())->between('2026-10-21 09:00', '2026-10-21 10:00')->create();

    CalendarCockpitServer::actingAs(User::factory()->create())
        ->tool(ListWeekCalendarItems::class)
        ->assertOk()
        ->assertStructuredContentPath('calendarItems', []);
});

test('a date that is not a real day is refused', function (string $date) {
    CalendarCockpitServer::actingAs(User::factory()->create())
        ->tool(ListWeekCalendarItems::class, ['date' => $date])
        ->assertHasErrors(['The date must be a real day, written as YYYY-MM-DD.']);
})->with(['2026-02-30', 'next week']);
