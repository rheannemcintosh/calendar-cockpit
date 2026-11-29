<?php

use App\Models\CalendarItem;
use App\Models\Category;
use App\Models\SubCategory;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a user with no categories or calendar items has an empty calendar item split', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('insights.calendar-items'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('insights/CalendarItems')
            ->where('calendarItemSplit', ['categories' => [], 'uncategorised' => 0]));
});

test('each category and sub-category shows how many calendar items it has, most first', function () {
    $user = User::factory()->create();

    $this->travelTo('2026-01-01 09:00:00');
    $health = Category::factory()->for($user)->create(['name' => 'Health', 'colour' => '#22C55E']);
    $dentist = SubCategory::factory()->for($health)->create(['emoji' => '🦷', 'name' => 'Dentist']);
    $gym = SubCategory::factory()->for($health)->create(['emoji' => '🏋️', 'name' => 'Gym']);

    $this->travelTo('2026-02-01 09:00:00');
    $work = Category::factory()->for($user)->create(['name' => 'Work', 'colour' => '#3B82F6']);
    $meetings = SubCategory::factory()->for($work)->create(['emoji' => '📅', 'name' => 'Meetings']);

    $this->travelTo('2026-03-01 09:00:00');
    $family = Category::factory()->for($user)->create(['name' => 'Family', 'colour' => '#EF4444']);

    CalendarItem::factory()->for($user)->create(['sub_category_id' => $dentist->id]);
    CalendarItem::factory()->count(2)->for($user)->create(['sub_category_id' => $gym->id]);
    CalendarItem::factory()->count(4)->for($user)->create(['sub_category_id' => $meetings->id]);

    $this->actingAs($user)
        ->get(route('insights.calendar-items'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendarItemSplit.categories', [
                [
                    'id' => $work->id, 'name' => 'Work', 'colour' => '#3B82F6', 'count' => 4,
                    'subCategories' => [
                        ['id' => $meetings->id, 'emoji' => '📅', 'name' => 'Meetings', 'count' => 4],
                    ],
                ],
                [
                    'id' => $health->id, 'name' => 'Health', 'colour' => '#22C55E', 'count' => 3,
                    'subCategories' => [
                        ['id' => $gym->id, 'emoji' => '🏋️', 'name' => 'Gym', 'count' => 2],
                        ['id' => $dentist->id, 'emoji' => '🦷', 'name' => 'Dentist', 'count' => 1],
                    ],
                ],
                ['id' => $family->id, 'name' => 'Family', 'colour' => '#EF4444', 'count' => 0, 'subCategories' => []],
            ])
            ->where('calendarItemSplit.uncategorised', 0));
});

test('sub-categories with no calendar items are listed with a count of 0', function () {
    $user = User::factory()->create();
    $category = Category::factory()->for($user)->create();
    $empty = SubCategory::factory()->for($category)->create();

    $this->actingAs($user)
        ->get(route('insights.calendar-items'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendarItemSplit.categories.0.count', 0)
            ->where('calendarItemSplit.categories.0.subCategories.0.id', $empty->id)
            ->where('calendarItemSplit.categories.0.subCategories.0.count', 0));
});

test('categories and sub-categories with the same number of calendar items are listed oldest first', function () {
    $user = User::factory()->create();

    $this->travelTo('2026-02-01 09:00:00');
    $newer = Category::factory()->for($user)->create();
    $newerSub = SubCategory::factory()->for($newer)->create();

    $this->travelTo('2026-01-01 09:00:00');
    $older = Category::factory()->for($user)->create();
    $olderSub = SubCategory::factory()->for($older)->create();

    $this->travelTo('2026-03-01 09:00:00');
    $laterInOlder = SubCategory::factory()->for($older)->create();

    $this->travelTo('2026-01-15 09:00:00');
    $earlierInOlder = SubCategory::factory()->for($older)->create();

    CalendarItem::factory()->count(2)->for($user)->create(['sub_category_id' => $newerSub->id]);
    foreach ([$olderSub, $laterInOlder, $earlierInOlder] as $subCategory) {
        CalendarItem::factory()->for($user)->create(['sub_category_id' => $subCategory->id]);
    }

    $this->actingAs($user)
        ->get(route('insights.calendar-items'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendarItemSplit.categories.0.id', $older->id)
            ->where('calendarItemSplit.categories.0.count', 3)
            ->where('calendarItemSplit.categories.0.subCategories.0.id', $olderSub->id)
            ->where('calendarItemSplit.categories.0.subCategories.1.id', $earlierInOlder->id)
            ->where('calendarItemSplit.categories.0.subCategories.2.id', $laterInOlder->id)
            ->where('calendarItemSplit.categories.1.id', $newer->id));
});

test('calendar items with no sub-category are counted as uncategorised', function () {
    $user = User::factory()->create();
    $subCategory = SubCategory::factory()->for(Category::factory()->for($user))->create();

    CalendarItem::factory()->for($user)->create(['sub_category_id' => $subCategory->id]);
    CalendarItem::factory()->count(3)->for($user)->create(['sub_category_id' => null]);

    $this->actingAs($user)
        ->get(route('insights.calendar-items'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendarItemSplit.categories.0.count', 1)
            ->where('calendarItemSplit.uncategorised', 3));
});

test('other users\' calendar items, categories and sub-categories are left out of the calendar item split', function () {
    $user = User::factory()->create();
    $mine = SubCategory::factory()->for(Category::factory()->for($user)->create(['name' => 'Mine']))->create();
    CalendarItem::factory()->for($user)->create(['sub_category_id' => $mine->id]);

    $other = User::factory()->create();
    $theirs = SubCategory::factory()->for(Category::factory()->for($other)->create(['name' => 'Theirs']))->create();
    CalendarItem::factory()->count(5)->for($other)->create(['sub_category_id' => $theirs->id]);
    CalendarItem::factory()->count(2)->for($other)->create(['sub_category_id' => null]);

    $this->actingAs($user)
        ->get(route('insights.calendar-items'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('calendarItemSplit.categories', 1)
            ->where('calendarItemSplit.categories.0.name', 'Mine')
            ->where('calendarItemSplit.categories.0.count', 1)
            ->where('calendarItemSplit.uncategorised', 0));
});
