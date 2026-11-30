<?php

use App\Models\CalendarItem;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->travelTo('2026-10-20 12:00:00'));

function cancelledDinner(User $user): CalendarItem
{
    return CalendarItem::factory()->for($user)->between('2026-10-21 19:00', '2026-10-21 21:00')->create(['title' => 'Dinner']);
}

test('guests cannot delete a calendar item', function () {
    $calendarItem = cancelledDinner(User::factory()->create());

    $this->delete(route('calendar-items.destroy', $calendarItem))->assertRedirect(route('login'));

    expect($calendarItem->fresh())->not->toBeNull();
});

test('a user can delete their calendar item and goes back to the list', function () {
    $user = User::factory()->create();
    $calendarItem = cancelledDinner($user);

    $this->actingAs($user)
        ->delete(route('calendar-items.destroy', $calendarItem))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Calendar item deleted.'])
        ->assertRedirect(route('calendar-items.index'));

    expect($calendarItem->fresh())->toBeNull();
});

test('deleting returns to the calendar view it was deleted from, on the day the calendar item was', function (string $view, string $redirect) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->delete(route('calendar-items.destroy', cancelledDinner($user)), ['view' => $view])
        ->assertSessionHasNoErrors()
        ->assertRedirect(url($redirect));
})->with([
    'list' => ['list', '/calendar-items'],
    'day' => ['day', '/calendar-items/day/2026-10-21'],
    'week' => ['week', '/calendar-items/week/2026-10-21'],
    'month' => ['month', '/calendar-items/month/2026-10-21'],
]);

test('deleting an earlier calendar item from the list returns to the list from its day', function () {
    $user = User::factory()->create();
    $calendarItem = CalendarItem::factory()->for($user)->between('2026-10-01 19:00', '2026-10-01 21:00')->create();

    $this->actingAs($user)
        ->delete(route('calendar-items.destroy', $calendarItem), ['view' => 'list'])
        ->assertRedirect(route('calendar-items.index', ['from' => '2026-10-01']));
});

test('a calendar view that does not exist is not returned to and nothing is deleted', function () {
    $user = User::factory()->create();
    $calendarItem = cancelledDinner($user);

    $this->actingAs($user)
        ->delete(route('calendar-items.destroy', $calendarItem), ['view' => 'https://example.com'])
        ->assertSessionHasErrors('view');

    expect($calendarItem->fresh())->not->toBeNull();
});

test('a deleted calendar item no longer shows on the day, week, month or list views', function () {
    $user = User::factory()->create();
    $calendarItem = cancelledDinner($user);
    CalendarItem::factory()->for($user)->between('2026-10-21 09:00', '2026-10-21 10:00')->create(['title' => 'Gym']);

    $this->actingAs($user)->delete(route('calendar-items.destroy', $calendarItem));

    foreach ([
        route('calendar-items.day', '2026-10-21') => 'items',
        route('calendar-items.week', '2026-10-21') => 'days',
        route('calendar-items.month', '2026-10-21') => 'weeks',
        route('calendar-items.index') => 'years',
    ] as $url => $prop) {
        $this->get($url)
            ->assertInertia(fn (Assert $page) => $page
                ->where($prop, fn ($shown): bool => ! str_contains(json_encode($shown), 'Dinner')
                    && str_contains(json_encode($shown), 'Gym')));
    }
});

test('deleting a calendar item takes its flags off it and keeps the flags', function () {
    $user = User::factory()->create();
    $flag = $user->flags()->firstOrFail();
    $calendarItem = cancelledDinner($user);
    $calendarItem->flags()->attach($flag);

    $this->actingAs($user)->delete(route('calendar-items.destroy', $calendarItem));

    expect($flag->fresh())->not->toBeNull()
        ->and($flag->calendarItems()->count())->toBe(0);
});

test('a user gets a not found page for another user\'s calendar item and nothing is deleted', function () {
    $calendarItem = cancelledDinner(User::factory()->create());

    $this->actingAs(User::factory()->create())
        ->delete(route('calendar-items.destroy', $calendarItem))
        ->assertNotFound();

    expect($calendarItem->fresh())->not->toBeNull();
});

test('a user gets a not found page for a calendar item that does not exist', function () {
    $this->actingAs(User::factory()->create())
        ->delete(route('calendar-items.destroy', 999))
        ->assertNotFound();
});
