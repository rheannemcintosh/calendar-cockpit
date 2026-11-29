<?php

use App\Models\CalendarItem;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

// Each label with a count of 0, except the counts given.
$rows = fn (array $labels, array $counts = []): array => array_map(
    fn (string $label): array => ['label' => $label, 'count' => $counts[$label] ?? 0],
    $labels,
);

test('a user with no calendar items has every day and month at 0 and no years', function () use ($days, $months, $rows) {
    $this->actingAs(User::factory()->create())
        ->get(route('insights.over-time'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('insights/OverTime')
            ->where('calendarItemSpread', [
                'days' => $rows($days),
                'months' => $rows($months),
                'years' => [],
            ]));
});

test('calendar items are counted on the day of the week, month and year they start', function () use ($days, $months, $rows) {
    $user = User::factory()->create();

    // Monday 2 March 2026, twice.
    CalendarItem::factory()->count(2)->for($user)->create(['starts_at' => '2026-03-02 09:00:00', 'ends_at' => '2026-03-02 10:00:00']);
    // Sunday 8 March 2026.
    CalendarItem::factory()->for($user)->create(['starts_at' => '2026-03-08 18:00:00', 'ends_at' => '2026-03-08 19:00:00']);
    // Friday 25 December 2026, all day.
    CalendarItem::factory()->for($user)->create(['starts_at' => '2026-12-25 00:00:00', 'ends_at' => '2026-12-25 23:59:00', 'all_day' => true]);
    // Wednesday 1 January 2025.
    CalendarItem::factory()->for($user)->create(['starts_at' => '2025-01-01 12:00:00', 'ends_at' => '2025-01-01 13:00:00']);

    $this->actingAs($user)
        ->get(route('insights.over-time'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendarItemSpread.days', $rows($days, ['Monday' => 2, 'Wednesday' => 1, 'Friday' => 1, 'Sunday' => 1]))
            ->where('calendarItemSpread.months', $rows($months, ['January' => 1, 'March' => 3, 'December' => 1]))
            ->where('calendarItemSpread.years', [
                ['label' => '2025', 'count' => 1],
                ['label' => '2026', 'count' => 4],
            ]));
});

test('a calendar item that runs past midnight is only counted on the day it starts', function () use ($days, $rows) {
    $user = User::factory()->create();

    // Saturday 31 December 2022 to Sunday 1 January 2023.
    CalendarItem::factory()->for($user)->create(['starts_at' => '2022-12-31 22:00:00', 'ends_at' => '2023-01-01 02:00:00']);

    $this->actingAs($user)
        ->get(route('insights.over-time'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendarItemSpread.days', $rows($days, ['Saturday' => 1]))
            ->where('calendarItemSpread.years', [['label' => '2022', 'count' => 1]]));
});

test('years between the earliest and latest calendar items with none are listed at 0', function () {
    $user = User::factory()->create();

    CalendarItem::factory()->for($user)->create(['starts_at' => '2023-06-01 09:00:00', 'ends_at' => '2023-06-01 10:00:00']);
    CalendarItem::factory()->for($user)->create(['starts_at' => '2026-06-01 09:00:00', 'ends_at' => '2026-06-01 10:00:00']);

    $this->actingAs($user)
        ->get(route('insights.over-time'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendarItemSpread.years', [
                ['label' => '2023', 'count' => 1],
                ['label' => '2024', 'count' => 0],
                ['label' => '2025', 'count' => 0],
                ['label' => '2026', 'count' => 1],
            ]));
});

test('other users\' calendar items are left out of the spread', function () {
    $user = User::factory()->create();
    CalendarItem::factory()->for($user)->create(['starts_at' => '2026-03-02 09:00:00', 'ends_at' => '2026-03-02 10:00:00']);

    CalendarItem::factory()->count(3)->for(User::factory())->create(['starts_at' => '2020-03-02 09:00:00', 'ends_at' => '2020-03-02 10:00:00']);

    $this->actingAs($user)
        ->get(route('insights.over-time'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendarItemSpread.days.0', ['label' => 'Monday', 'count' => 1])
            ->where('calendarItemSpread.years', [['label' => '2026', 'count' => 1]]));
});
