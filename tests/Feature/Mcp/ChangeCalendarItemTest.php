<?php

use App\Enums\Firmness;
use App\Enums\TimeType;
use App\Mcp\Servers\CalendarCockpitServer;
use App\Mcp\Tools\ChangeCalendarItem;
use App\Models\CalendarItem;
use App\Models\Category;
use App\Models\Flag;
use App\Models\SubCategory;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Laravel\Mcp\Server\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

// Location search is not on unless a test turns it on.
beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.mapbox.token' => null]);
    $this->user = User::factory()->create();
});

/**
 * A calendar item of the user's, on 21 October from 2pm to 3pm unless told otherwise.
 *
 * @param  array<string, mixed>  $details
 */
function existingItem(User $user, array $details = [], string $from = '2026-10-21 14:00', string $to = '2026-10-21 15:00'): CalendarItem
{
    return CalendarItem::factory()->for($user)->between($from, $to)->create([
        'title' => 'Check-up',
        'sub_category_id' => null,
        'time_type' => TimeType::Exact,
        'firmness' => Firmness::Confirmed,
        ...$details,
    ]);
}

/**
 * @param  array<string, mixed>  $changes
 */
function change(User $user, CalendarItem $calendarItem, array $changes): TestResponse
{
    return CalendarCockpitServer::actingAs($user)->tool(ChangeCalendarItem::class, ['id' => $calendarItem->id, ...$changes]);
}

function subCategoryWithDefault(User $user, TimeType $defaultTimeType): SubCategory
{
    return SubCategory::factory()
        ->for(Category::factory()->for($user))
        ->create(['default_time_type' => $defaultTimeType]);
}

/**
 * Turn location search on, with Mapbox finding one place, or none.
 */
function findPlace(bool $found = true): void
{
    config(['services.mapbox.token' => 'pk.test-token']);

    Http::fake(['https://api.mapbox.com/*' => Http::response(['features' => $found ? [
        ['properties' => ['mapbox_id' => 'a', 'name' => 'Smile Dental', 'full_address' => '1 High Street, Leeds', 'coordinates' => ['latitude' => 53.8, 'longitude' => -1.55]]],
    ] : []])]);
}

test('only what is given changes', function () {
    $subCategory = subCategoryWithDefault($this->user, TimeType::Window);
    $flag = $this->user->flags()->firstOrFail();
    $calendarItem = existingItem($this->user, [
        'sub_category_id' => $subCategory->id,
        'time_type' => TimeType::Approximate,
        'time_type_overridden' => true,
        'firmness' => Firmness::Tentative,
        'minutes_before' => 20,
        'minutes_after' => 10,
        'location_name' => 'Smile Dental',
        'location_address' => '1 High Street, Leeds',
        'location_latitude' => 53.8,
        'location_longitude' => -1.55,
    ]);
    $calendarItem->flags()->attach($flag);
    $before = $calendarItem->fresh()->attributesToArray();

    change($this->user, $calendarItem, ['title' => ' Dentist '])
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.id', $calendarItem->id)
        ->assertStructuredContentPath('calendarItem.title', 'Dentist');

    $after = $calendarItem->fresh();
    expect(Arr::except($after->attributesToArray(), ['title', 'updated_at']))->toBe(Arr::except($before, ['title', 'updated_at']))
        ->and($after->flags->modelKeys())->toBe([$flag->id]);
    Http::assertNothingSent();
});

test('its times move as asked, with the other end worked out', function (array $times, array $changes, string $startsAt, string $endsAt) {
    change($this->user, existingItem($this->user, [], ...$times), $changes)
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.allDay', false)
        ->assertStructuredContentPath('calendarItem.startsAt', $startsAt)
        ->assertStructuredContentPath('calendarItem.endsAt', $endsAt);
})->with([
    'another day' => [['2026-10-21 14:00', '2026-10-21 15:00'], ['date' => '2026-10-23'], '2026-10-23T14:00', '2026-10-23T15:00'],
    'a later start' => [['2026-10-21 14:00', '2026-10-21 15:00'], ['start_time' => '16:30'], '2026-10-21T16:30', '2026-10-21T17:30'],
    'an earlier start' => [['2026-10-21 14:00', '2026-10-21 15:00'], ['start_time' => '10:00'], '2026-10-21T10:00', '2026-10-21T11:00'],
    'a start that takes it past midnight' => [['2026-10-21 14:00', '2026-10-21 15:00'], ['start_time' => '23:30'], '2026-10-21T23:30', '2026-10-22T00:30'],
    'a new end' => [['2026-10-21 14:00', '2026-10-21 15:00'], ['end_time' => '17:00'], '2026-10-21T14:00', '2026-10-21T17:00'],
    'everything' => [['2026-10-21 14:00', '2026-10-21 15:00'], ['date' => '2026-11-01', 'start_time' => '22:00', 'end_date' => '2026-11-02', 'end_time' => '01:00'], '2026-11-01T22:00', '2026-11-02T01:00'],
    'past midnight, on another day' => [['2026-10-21 22:00', '2026-10-22 01:00'], ['date' => '2026-10-30'], '2026-10-30T22:00', '2026-10-31T01:00'],
    'past midnight, ending later' => [['2026-10-21 22:00', '2026-10-22 01:00'], ['end_time' => '02:00'], '2026-10-21T22:00', '2026-10-22T02:00'],
    'past midnight, now within a day' => [['2026-10-21 22:00', '2026-10-22 01:00'], ['start_time' => '19:00', 'end_time' => '21:00'], '2026-10-21T19:00', '2026-10-21T21:00'],
    'over several days, ending later' => [['2026-10-21 09:00', '2026-10-23 17:00'], ['end_time' => '18:00'], '2026-10-21T09:00', '2026-10-23T18:00'],
]);

test('an all-day calendar item keeps how many days it covers when it moves', function () {
    $holiday = existingItem($this->user, ['all_day' => true], '2026-10-21 00:00', '2026-10-24 00:00');

    change($this->user, $holiday, ['date' => '2026-10-28'])
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.allDay', true)
        ->assertStructuredContentPath('calendarItem.startsAt', '2026-10-28T00:00')
        ->assertStructuredContentPath('calendarItem.endsAt', '2026-10-31T00:00');
});

test('it can become all day, covering only the days it was on', function (string $to) {
    change($this->user, existingItem($this->user, ['minutes_before' => 20], '2026-10-21 22:00', $to), ['all_day' => true])
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.allDay', true)
        ->assertStructuredContentPath('calendarItem.startsAt', '2026-10-21T00:00')
        ->assertStructuredContentPath('calendarItem.endsAt', '2026-10-22T00:00')
        ->assertStructuredContentPath('calendarItem.minutesBefore', 0);
})->with(['2026-10-21 23:00', '2026-10-22 00:00']);

test('giving an all-day calendar item times gives it its sub-category\'s time type too', function () {
    $calendarItem = existingItem($this->user, [
        'all_day' => true,
        'sub_category_id' => subCategoryWithDefault($this->user, TimeType::Window)->id,
    ], '2026-10-21 00:00', '2026-10-22 00:00');

    change($this->user, $calendarItem, ['start_time' => '09:00'])->assertHasErrors(['Please choose an end time.']);

    change($this->user, $calendarItem, ['start_time' => '09:00', 'end_time' => '10:00'])
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.allDay', false)
        ->assertStructuredContentPath('calendarItem.startsAt', '2026-10-21T09:00')
        ->assertStructuredContentPath('calendarItem.endsAt', '2026-10-21T10:00')
        ->assertStructuredContentPath('calendarItem.timeType', 'Between');
});

test('a new sub-category brings its default time type, unless the user chose one', function (bool $overridden, array $changes, string $timeType) {
    $calendarItem = existingItem($this->user, [
        'sub_category_id' => subCategoryWithDefault($this->user, TimeType::Exact)->id,
        'time_type' => $overridden ? TimeType::Block : TimeType::Exact,
        'time_type_overridden' => $overridden,
    ]);

    change($this->user, $calendarItem, ['sub_category_id' => subCategoryWithDefault($this->user, TimeType::Window)->id, ...$changes])
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.timeType', $timeType);
})->with([
    'not chosen' => [false, [], 'Between'],
    'chosen before' => [true, [], 'Set aside'],
    'chosen now' => [false, ['time_type' => 'approximate'], 'About'],
]);

test('firmness, flags and the time around it can change', function () {
    [$first, $second] = $this->user->flags()->orderBy('id')->take(2)->get()->all();
    $calendarItem = existingItem($this->user);
    $calendarItem->flags()->attach($first);

    change($this->user, $calendarItem, ['firmness' => 'idea', 'flag_ids' => [$second->id], 'minutes_after' => 15])
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.firmness', 'Idea')
        ->assertStructuredContentPath('calendarItem.flags', [$second->name])
        ->assertStructuredContentPath('calendarItem.minutesAfter', 15);

    change($this->user, $calendarItem, ['flag_ids' => [], 'minutes_after' => 0])
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.flags', [])
        ->assertStructuredContentPath('calendarItem.minutesAfter', 0);
});

test('a location can be changed', function () {
    findPlace();

    change($this->user, existingItem($this->user), ['location' => 'Smile Dental, Leeds'])
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.location', ['name' => 'Smile Dental', 'address' => '1 High Street, Leeds']);

    expect(CalendarItem::sole()->location_latitude)->toBe(53.8);
});

test('a sub-category and location can be taken off, and nothing else can', function (?string $empty) {
    $calendarItem = existingItem($this->user, [
        'sub_category_id' => subCategoryWithDefault($this->user, TimeType::Exact)->id,
        'location_name' => 'Smile Dental',
        'location_latitude' => 53.8,
        'location_longitude' => -1.55,
    ]);

    change($this->user, $calendarItem, ['sub_category_id' => $empty, 'location' => $empty, 'title' => $empty])
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.title', 'Check-up')
        ->assertStructuredContentPath('calendarItem.subCategory', null)
        ->assertStructuredContentPath('calendarItem.location', null);

    expect($calendarItem->fresh()->location_latitude)->toBeNull();
})->with([null, '']);

test('details the edit form would refuse change nothing, and say what was wrong', function (array $changes, string $message) {
    $calendarItem = existingItem($this->user);
    $before = $calendarItem->fresh()->attributesToArray();

    change($this->user, $calendarItem, ['title' => 'Changed', 'location' => 'Leeds', ...$changes])->assertHasErrors([$message]);

    expect($calendarItem->fresh()->attributesToArray())->toBe($before);
    Http::assertNothingSent();
})->with([
    'a title that is too long' => [['title' => str_repeat('a', 256)], '255'],
    'not a real day' => [['date' => '2026-02-30'], 'The date must be a real day, written as YYYY-MM-DD.'],
    'not a real time' => [['start_time' => '2pm'], 'The start time must be a real time, written as HH:MM.'],
    'an end before the start' => [['end_time' => '13:00'], 'The end must be after the start.'],
    'an end date before the start' => [['end_date' => '2026-10-20'], 'The end must be after the start.'],
    'all day that is not true or false' => [['all_day' => 'perhaps'], 'All day must be true or false.'],
    'too long before' => [['minutes_before' => 721], 'up to 12 hours'],
    'an unknown firmness' => [['firmness' => 'maybe'], 'The firmness must be one of: confirmed, tentative, idea.'],
]);

test('nothing changes when the location cannot be found or searched for', function (Closure $search, string $message) {
    $search();
    $calendarItem = existingItem($this->user);

    change($this->user, $calendarItem, ['title' => 'Changed', 'location' => 'Nowhere'])->assertHasErrors([$message]);

    expect($calendarItem->fresh()->title)->toBe('Check-up');
})->with([
    'not found' => [fn () => findPlace(false), 'No place was found for that location, so nothing was changed.'],
    'no Mapbox token' => [fn () => null, 'Location search is not available right now, so nothing was changed.'],
]);

test('it says so when there is nothing to change', function () {
    change($this->user, existingItem($this->user), [])->assertHasErrors(['Nothing to change was given']);
});

test('another user\'s calendar item is refused, just like one that does not exist', function () {
    $theirs = existingItem(User::factory()->create());
    $message = 'The user has no calendar item with that id, so nothing was changed.';

    change($this->user, $theirs, ['title' => 'Changed'])->assertHasErrors([$message]);
    CalendarCockpitServer::actingAs($this->user)
        ->tool(ChangeCalendarItem::class, ['id' => $theirs->id + 1, 'title' => 'Changed'])
        ->assertHasErrors([$message]);

    expect($theirs->fresh()->title)->toBe('Check-up');
});

test('another user\'s sub-category or flag is refused', function () {
    $other = User::factory()->create();
    $calendarItem = existingItem($this->user);

    change($this->user, $calendarItem, ['sub_category_id' => subCategoryWithDefault($other, TimeType::Exact)->id])
        ->assertHasErrors(['The sub-category must be the id of one of the user\'s own']);
    change($this->user, $calendarItem, ['flag_ids' => [Flag::whereBelongsTo($other)->firstOrFail()->id]])
        ->assertHasErrors(['The flags must be a list of the ids of the user\'s own flags']);

    expect($calendarItem->fresh())->sub_category_id->toBeNull()->flags->toBeEmpty();
});

test('the change is in its history, as made by the user', function () {
    $calendarItem = existingItem($this->user);

    change($this->user, $calendarItem, ['title' => 'Dentist'])->assertOk();

    $activity = Activity::query()->whereMorphedTo('subject', $calendarItem)->latest('id')->firstOrFail();
    expect($activity->event)->toBe('updated')
        ->and($activity->causer->is($this->user))->toBeTrue();

    $this->actingAs($this->user)
        ->get(route('calendar-items.history', $calendarItem))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('entries.0.event', 'updated')
            ->where('entries.0.changes', [['field' => 'title', 'label' => 'Title', 'old' => 'Check-up', 'new' => 'Dentist']]));
});
