<?php

use App\Models\Category;
use App\Models\SubCategory;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a user with no categories has an empty split', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('insights.sub-categories'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('insights/SubCategories')
            ->where('subCategorySplit', []));
});

test('each category shows how many sub-categories it has, most first', function () {
    $user = User::factory()->create();

    $this->travelTo('2026-01-01 09:00:00');
    $health = Category::factory()->for($user)->create(['name' => 'Health', 'colour' => '#22C55E']);

    $this->travelTo('2026-02-01 09:00:00');
    $work = Category::factory()->for($user)->create(['name' => 'Work', 'colour' => '#3B82F6']);

    $this->travelTo('2026-03-01 09:00:00');
    $family = Category::factory()->for($user)->create(['name' => 'Family', 'colour' => '#EF4444']);

    SubCategory::factory()->for($health)->create();
    SubCategory::factory()->count(3)->for($work)->create();

    $this->actingAs($user)
        ->get(route('insights.sub-categories'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('subCategorySplit', [
                ['id' => $work->id, 'name' => 'Work', 'colour' => '#3B82F6', 'count' => 3],
                ['id' => $health->id, 'name' => 'Health', 'colour' => '#22C55E', 'count' => 1],
                ['id' => $family->id, 'name' => 'Family', 'colour' => '#EF4444', 'count' => 0],
            ]));
});

test('categories with the same number of sub-categories are listed oldest first', function () {
    $user = User::factory()->create();

    $this->travelTo('2026-02-01 09:00:00');
    $newer = Category::factory()->for($user)->create(['name' => 'Newer']);

    $this->travelTo('2026-01-01 09:00:00');
    $older = Category::factory()->for($user)->create(['name' => 'Older']);

    $this->travelTo('2026-03-01 09:00:00');
    $alsoNewer = Category::factory()->for($user)->create(['name' => 'Also newer']);
    $alsoOlder = Category::factory()->for($user)->create(['name' => 'Also older']);

    foreach ([$newer, $older, $alsoNewer, $alsoOlder] as $category) {
        SubCategory::factory()->count(2)->for($category)->create();
    }

    $this->actingAs($user)
        ->get(route('insights.sub-categories'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('subCategorySplit.0.id', $older->id)
            ->where('subCategorySplit.1.id', $newer->id)
            ->where('subCategorySplit.2.id', $alsoNewer->id)
            ->where('subCategorySplit.3.id', $alsoOlder->id));
});

test('other users\' categories and sub-categories are left out of the split', function () {
    $user = User::factory()->create();
    $mine = Category::factory()->for($user)->create(['name' => 'Mine']);
    SubCategory::factory()->for($mine)->create();

    $theirs = Category::factory()->create(['name' => 'Theirs']);
    SubCategory::factory()->count(4)->for($theirs)->create();

    $this->actingAs($user)
        ->get(route('insights.sub-categories'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('subCategorySplit', 1)
            ->where('subCategorySplit.0.name', 'Mine')
            ->where('subCategorySplit.0.count', 1));
});
