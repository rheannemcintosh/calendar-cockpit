<?php

use App\Mcp\Servers\CalendarCockpitServer;
use App\Mcp\Tools\ListDayCalendarItems;
use App\Models\CalendarItem;
use App\Models\Category;
use App\Models\SubCategory;
use App\Models\User;

// Pin now to midday on Tuesday 20 October 2026, UTC.
beforeEach(fn () => $this->travelTo('2026-10-20 12:00:00'));

test('the server offers the day tool, which only reads', function () {
    CalendarCockpitServer::actingAs(User::factory()->create())
        ->tools()
        ->assertRegistered(ListDayCalendarItems::class);

    expect((new ListDayCalendarItems)->toArray()['annotations'])
        ->toMatchArray(['readOnlyHint' => true, 'idempotentHint' => true]);
});

test('it lists a day\'s calendar items in start order, with their details', function () {
    $user = User::factory()->create();
    $subCategory = SubCategory::factory()
        ->for(Category::factory()->for($user)->create(['name' => 'Health']))
        ->create(['name' => 'Dentist', 'emoji' => '🦷']);
    $flag = $user->flags()->where('name', 'Pre-Paid')->sole();

    $dentist = CalendarItem::factory()->for($user)->for($subCategory)
        ->between('2026-10-21 14:00', '2026-10-21 15:00')
        ->window()
        ->tentative()
        ->withTimeAround(30, 15)
        ->create([
            'title' => 'Check-up',
            'location_name' => 'Smile Dental',
            'location_address' => '1 High Street',
            'location_latitude' => 51.5,
            'location_longitude' => -0.12,
        ]);
    $dentist->flags()->attach($flag);

    $breakfast = CalendarItem::factory()->for($user)
        ->between('2026-10-21 08:00', '2026-10-21 09:00')
        ->create(['title' => 'Breakfast']);

    CalendarCockpitServer::actingAs($user)
        ->tool(ListDayCalendarItems::class, ['date' => '2026-10-21'])
        ->assertOk()
        ->assertStructuredContentPath('date', '2026-10-21')
        ->assertStructuredContentCount(2, 'calendarItems')
        ->assertStructuredContentPath('calendarItems.0.id', $breakfast->id)
        ->assertStructuredContentPath('calendarItems.0.subCategory', null)
        ->assertStructuredContentPath('calendarItems.0.flags', [])
        ->assertStructuredContentPath('calendarItems.1', [
            'id' => $dentist->id,
            'title' => 'Check-up',
            'allDay' => false,
            'startsAt' => '2026-10-21T14:00',
            'endsAt' => '2026-10-21T15:00',
            'minutesBefore' => 30,
            'minutesAfter' => 15,
            'timeType' => 'Between',
            'firmness' => 'Tentative',
            'category' => 'Health',
            'subCategory' => ['name' => 'Dentist', 'emoji' => '🦷'],
            'flags' => ['Pre-Paid'],
            'location' => ['name' => 'Smile Dental', 'address' => '1 High Street'],
        ]);
});

test('it lists today in the user\'s timezone when no date is given', function () {
    // Midday UTC on the 20th is already the 21st in Auckland.
    $user = User::factory()->create(['timezone' => 'Pacific/Auckland']);
    CalendarItem::factory()->for($user)->between('2026-10-20 10:00', '2026-10-20 11:00')->create(['title' => 'Yesterday']);
    CalendarItem::factory()->for($user)->between('2026-10-21 10:00', '2026-10-21 11:00')->create(['title' => 'Today']);

    CalendarCockpitServer::actingAs($user)
        ->tool(ListDayCalendarItems::class)
        ->assertOk()
        ->assertStructuredContentPath('date', '2026-10-21')
        ->assertStructuredContentCount(1, 'calendarItems')
        ->assertStructuredContentPath('calendarItems.0.title', 'Today');
});

test('it includes all-day calendar items and ones reaching onto the day from either side', function () {
    $user = User::factory()->create();
    CalendarItem::factory()->for($user)->allDay('2026-10-21')->create(['title' => 'Birthday']);
    CalendarItem::factory()->for($user)->between('2026-10-20 22:00', '2026-10-20 23:30')->withTimeAround(0, 60)->create(['title' => 'Late film']);
    CalendarItem::factory()->for($user)->between('2026-10-20 20:00', '2026-10-20 21:00')->create(['title' => 'The evening before']);

    CalendarCockpitServer::actingAs($user)
        ->tool(ListDayCalendarItems::class, ['date' => '2026-10-21'])
        ->assertOk()
        ->assertSee(['Birthday', 'Late film'])
        ->assertDontSee('The evening before');
});

test('a day with nothing on it gives an empty list', function () {
    CalendarCockpitServer::actingAs(User::factory()->create())
        ->tool(ListDayCalendarItems::class, ['date' => '2026-10-21'])
        ->assertOk()
        ->assertStructuredContentPath('calendarItems', []);
});

test('it never lists another user\'s calendar items', function () {
    $user = User::factory()->create();
    CalendarItem::factory()->for($user)->between('2026-10-21 09:00', '2026-10-21 10:00')->create(['title' => 'Mine']);
    CalendarItem::factory()->for(User::factory())->between('2026-10-21 09:00', '2026-10-21 10:00')->create(['title' => 'Someone else\'s']);

    CalendarCockpitServer::actingAs($user)
        ->tool(ListDayCalendarItems::class, ['date' => '2026-10-21'])
        ->assertOk()
        ->assertStructuredContentCount(1, 'calendarItems')
        ->assertSee('Mine')
        ->assertDontSee('Someone else\'s');
});

test('a date that is not a real day is refused', function (string $date) {
    CalendarCockpitServer::actingAs(User::factory()->create())
        ->tool(ListDayCalendarItems::class, ['date' => $date])
        ->assertHasErrors(['The date must be a real day, written as YYYY-MM-DD.']);
})->with(['2026-02-30', '21/10/2026', 'tomorrow']);
