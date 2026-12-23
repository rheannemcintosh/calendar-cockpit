<?php

use App\Enums\Firmness;
use App\Enums\TimeType;
use App\Mcp\Servers\CalendarCockpitServer;
use App\Mcp\Tools\AddCalendarItem;
use App\Models\CalendarItem;
use App\Models\Category;
use App\Models\Flag;
use App\Models\SubCategory;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

// Neither suggestions nor location search are on unless a test turns them on.
beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.typesafe.key' => null, 'services.mapbox.token' => null]);
    $this->user = User::factory()->create();
});

/**
 * The least Claude can give: a title and a time.
 *
 * @param  array<string, mixed>  $details
 * @return array<string, mixed>
 */
function plan(array $details = []): array
{
    return ['title' => 'Check-up', 'date' => '2026-10-21', 'start_time' => '14:00', 'end_time' => '15:00', ...$details];
}

function subCategoryOf(User $user, TimeType $defaultTimeType = TimeType::Exact): SubCategory
{
    return SubCategory::factory()
        ->for(Category::factory()->for($user)->create(['name' => 'Health']))
        ->create(['name' => 'Dentist', 'default_time_type' => $defaultTimeType]);
}

/**
 * Turn suggestions on, with Jev choosing the given sub-category.
 */
function suggestSubCategory(SubCategory $subCategory, float $confidence = 0.97): void
{
    config([
        'services.typesafe.key' => 'ts-test-key',
        'services.typesafe.sub_category_suggestion_confidence' => 0.4,
    ]);

    Http::fake(['https://api.typesafe.ai/*' => Http::response([
        'model' => 'jev-1.14.0',
        'answers' => ['sub_category' => [
            'type' => 'choice',
            'choice' => (string) $subCategory->id,
            'confidence' => $confidence,
            'probabilities' => [(string) $subCategory->id => $confidence],
        ]],
        'usage' => ['input_tokens' => 500, 'output_tokens' => 50],
    ])]);
}

/**
 * Turn location search on, with Mapbox finding the given places.
 *
 * @param  list<array<string, mixed>>  $places
 */
function findPlaces(array $places, int $status = 200): void
{
    config(['services.mapbox.token' => 'pk.test-token']);

    Http::fake(['https://api.mapbox.com/*' => Http::response([
        'features' => array_map(fn (array $properties): array => ['properties' => $properties], $places),
    ], $status)]);
}

test('a title and a time are enough, with the create form\'s defaults for the rest', function () {
    CalendarCockpitServer::actingAs($this->user)
        ->tool(AddCalendarItem::class, plan(['title' => '  Check-up  ']))
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.title', 'Check-up')
        ->assertStructuredContentPath('calendarItem.startsAt', '2026-10-21T14:00')
        ->assertStructuredContentPath('calendarItem.endsAt', '2026-10-21T15:00')
        ->assertStructuredContentPath('calendarItem.firmness', 'Confirmed')
        ->assertStructuredContentPath('calendarItem.timeType', 'Exact')
        ->assertStructuredContentPath('calendarItem.subCategory', null)
        ->assertStructuredContentPath('calendarItem.flags', [])
        ->assertStructuredContentPath('calendarItem.location', null);

    $calendarItem = CalendarItem::sole();

    expect($calendarItem->user_id)->toBe($this->user->id)
        ->and($calendarItem->title)->toBe('Check-up')
        ->and($calendarItem->all_day)->toBeFalse()
        ->and($calendarItem->minutes_before)->toBe(0)
        ->and($calendarItem->time_type_overridden)->toBeFalse();
});

test('details left empty count as not given', function () {
    CalendarCockpitServer::actingAs($this->user)
        ->tool(AddCalendarItem::class, plan(['end_date' => null, 'sub_category_id' => null, 'time_type' => null, 'firmness' => '', 'flag_ids' => [], 'location' => '']))
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.firmness', 'Confirmed');
});

test('it can run over several days, or past midnight', function () {
    CalendarCockpitServer::actingAs($this->user)
        ->tool(AddCalendarItem::class, ['title' => 'Holiday', 'date' => '2026-10-21', 'end_date' => '2026-10-23', 'all_day' => true])
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.allDay', true)
        ->assertStructuredContentPath('calendarItem.endsAt', '2026-10-24T00:00');

    CalendarCockpitServer::actingAs($this->user)
        ->tool(AddCalendarItem::class, plan(['start_time' => '22:00', 'end_date' => '2026-10-22', 'end_time' => '01:00']))
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.endsAt', '2026-10-22T01:00');
});

test('the suggested sub-category is used, with its default time type', function () {
    suggestSubCategory(subCategoryOf($this->user, TimeType::Window));

    CalendarCockpitServer::actingAs($this->user)
        ->tool(AddCalendarItem::class, plan())
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.category', 'Health')
        ->assertStructuredContentPath('calendarItem.subCategory.name', 'Dentist')
        ->assertStructuredContentPath('calendarItem.timeType', 'Between');

    expect(CalendarItem::sole()->time_type_overridden)->toBeFalse();
});

test('it is added without a sub-category when there is no confident suggestion', function () {
    suggestSubCategory(subCategoryOf($this->user), confidence: 0.1);

    CalendarCockpitServer::actingAs($this->user)
        ->tool(AddCalendarItem::class, plan())
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.subCategory', null);
});

test('a sub-category and time type that are given are kept, without asking for a suggestion', function () {
    $given = subCategoryOf($this->user);
    suggestSubCategory(SubCategory::factory()->for($given->category)->create(['name' => 'Doctor']));

    CalendarCockpitServer::actingAs($this->user)
        ->tool(AddCalendarItem::class, plan(['sub_category_id' => $given->id, 'time_type' => 'approximate']))
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.timeType', 'About');

    expect(CalendarItem::sole())
        ->sub_category_id->toBe($given->id)
        ->time_type_overridden->toBeTrue();
    Http::assertNothingSent();
});

test('firmness, flags, time around it and a location are saved', function () {
    findPlaces([
        ['mapbox_id' => 'a', 'name' => 'Smile Dental', 'full_address' => '1 High Street, Leeds', 'coordinates' => ['latitude' => 53.8, 'longitude' => -1.55]],
        ['mapbox_id' => 'b', 'name' => 'Another Dental', 'full_address' => '2 High Street, York', 'coordinates' => ['latitude' => 53.9, 'longitude' => -1.08]],
    ]);
    $important = $this->user->flags()->where('name', 'Important')->sole();

    CalendarCockpitServer::actingAs($this->user)
        ->tool(AddCalendarItem::class, plan([
            'firmness' => 'tentative',
            'flag_ids' => [$important->id],
            'minutes_before' => 30,
            'location' => 'Smile Dental, Leeds',
        ]))
        ->assertOk()
        ->assertStructuredContentPath('calendarItem.firmness', 'Tentative')
        ->assertStructuredContentPath('calendarItem.flags', ['Important'])
        ->assertStructuredContentPath('calendarItem.minutesBefore', 30)
        ->assertStructuredContentPath('calendarItem.location', ['name' => 'Smile Dental', 'address' => '1 High Street, Leeds']);

    expect(CalendarItem::sole())
        ->firmness->toBe(Firmness::Tentative)
        ->location_latitude->toBe(53.8)
        ->location_longitude->toBe(-1.55)
        ->flags->modelKeys()->toBe([$important->id]);
    Http::assertSent(fn (Request $request): bool => $request['q'] === 'Smile Dental, Leeds');
});

test('nothing is added when the location cannot be found', function () {
    findPlaces([]);

    CalendarCockpitServer::actingAs($this->user)
        ->tool(AddCalendarItem::class, plan(['location' => 'Nowhere']))
        ->assertHasErrors(['No place was found for that location, so nothing was added.']);

    expect(CalendarItem::count())->toBe(0);
});

test('nothing is added when locations cannot be searched for', function (Closure $breakSearch) {
    $breakSearch();

    CalendarCockpitServer::actingAs($this->user)
        ->tool(AddCalendarItem::class, plan(['location' => 'Leeds']))
        ->assertHasErrors(['Location search is not available right now, so nothing was added.']);

    expect(CalendarItem::count())->toBe(0);
})->with([
    'no Mapbox token' => [fn () => null],
    'Mapbox answers with an error' => [fn () => findPlaces([], 500)],
]);

test('details the create form would refuse add nothing, and say what was wrong', function (array $details, string $message) {
    // Refused before any other service is asked.
    suggestSubCategory(subCategoryOf($this->user));

    CalendarCockpitServer::actingAs($this->user)
        ->tool(AddCalendarItem::class, plan(['location' => 'Leeds', ...$details]))
        ->assertHasErrors([$message]);

    expect(CalendarItem::count())->toBe(0);
    Http::assertNothingSent();
})->with([
    'no title' => [['title' => '  '], 'Please enter a title.'],
    'a title that is too long' => [['title' => str_repeat('a', 256)], '255'],
    'no date' => [['date' => null], 'Please choose a date.'],
    'not a real day' => [['date' => '2026-02-30'], 'The date must be a real day, written as YYYY-MM-DD.'],
    'no end time' => [['end_time' => null], 'Please choose an end time.'],
    'not a real time' => [['start_time' => '2pm'], 'The start time must be a real time, written as HH:MM.'],
    'an end before the start' => [['end_time' => '13:00'], 'The end must be after the start.'],
    'an end date before the start' => [['end_date' => '2026-10-20'], 'The end must be after the start.'],
    'too long before' => [['minutes_before' => 721], 'up to 12 hours'],
    'an unknown time type' => [['time_type' => 'Between'], 'The time type must be one of: exact, window, block, approximate.'],
    'an unknown firmness' => [['firmness' => 'maybe'], 'The firmness must be one of: confirmed, tentative, idea.'],
    'flags by name' => [['flag_ids' => ['Important']], 'The flags must be a list of the ids'],
    'a location that is not text' => [['location' => ['Leeds']], 'The location field must be a string.'],
]);

test('another user\'s sub-category or flag is refused', function () {
    $other = User::factory()->create();

    CalendarCockpitServer::actingAs($this->user)
        ->tool(AddCalendarItem::class, plan(['sub_category_id' => subCategoryOf($other)->id]))
        ->assertHasErrors(['The sub-category must be the id of one of the user\'s own']);

    CalendarCockpitServer::actingAs($this->user)
        ->tool(AddCalendarItem::class, plan(['flag_ids' => [Flag::whereBelongsTo($other)->firstOrFail()->id]]))
        ->assertHasErrors(['The flags must be a list of the ids of the user\'s own flags']);

    expect(CalendarItem::count())->toBe(0);
});

test('it is on the calendar in the app, with its history showing it being created', function () {
    CalendarCockpitServer::actingAs($this->user)->tool(AddCalendarItem::class, plan())->assertOk();

    $this->actingAs($this->user)
        ->get(route('calendar-items.day', '2026-10-21'))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('items', 1)->where('items.0.title', 'Check-up'));

    $this->get(route('calendar-items.history', CalendarItem::sole()))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('entries', 1)->where('entries.0.event', 'created'));
});
