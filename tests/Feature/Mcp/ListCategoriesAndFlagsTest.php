<?php

use App\Enums\FlagIcon;
use App\Mcp\Servers\CalendarCockpitServer;
use App\Mcp\Tools\ListCategoriesAndFlags;
use App\Models\Category;
use App\Models\Flag;
use App\Models\SubCategory;
use App\Models\User;

test('it lists categories and their sub-categories in alphabetical order, with their emojis and descriptions', function () {
    $user = User::factory()->create();
    $social = Category::factory()->for($user)->create(['name' => 'Social', 'description' => null]);
    $health = Category::factory()->for($user)->create(['name' => 'health', 'description' => 'Looking after myself']);
    $gym = SubCategory::factory()->for($health)->create(['name' => 'Gym', 'emoji' => '🏃', 'description' => null]);
    $dentist = SubCategory::factory()->for($health)->create(['name' => 'dentist', 'emoji' => '🦷', 'description' => 'Check-ups and fillings']);

    CalendarCockpitServer::actingAs($user)
        ->tool(ListCategoriesAndFlags::class)
        ->assertOk()
        ->assertStructuredContentPath('categories', [
            [
                'id' => $health->id,
                'name' => 'health',
                'description' => 'Looking after myself',
                'subCategories' => [
                    ['id' => $dentist->id, 'name' => 'dentist', 'emoji' => '🦷', 'description' => 'Check-ups and fillings'],
                    ['id' => $gym->id, 'name' => 'Gym', 'emoji' => '🏃', 'description' => null],
                ],
            ],
            ['id' => $social->id, 'name' => 'Social', 'description' => null, 'subCategories' => []],
        ]);
});

test('it lists flags in the order the app shows them, with their icons', function () {
    $user = User::factory()->create();
    Flag::factory()->for($user)->create(['name' => 'Away', 'icon' => FlagIcon::Plane]);

    CalendarCockpitServer::actingAs($user)
        ->tool(ListCategoriesAndFlags::class)
        ->assertOk()
        ->assertStructuredContentCount(4, 'flags')
        ->assertStructuredContentPath('flags.0.name', 'Pre-Paid')
        ->assertStructuredContentPath('flags.0.icon', 'Pound sign')
        ->assertStructuredContentPath('flags.3.name', 'Away')
        ->assertStructuredContentPath('flags.3.icon', 'Plane');
});

test('it never lists another user\'s categories, sub-categories or flags', function () {
    $other = User::factory()->create();
    SubCategory::factory()
        ->for(Category::factory()->for($other)->create(['name' => 'Their category']))
        ->create(['name' => 'Their sub-category']);
    Flag::factory()->for($other)->create(['name' => 'Their flag']);

    CalendarCockpitServer::actingAs(User::factory()->create())
        ->tool(ListCategoriesAndFlags::class)
        ->assertOk()
        ->assertStructuredContentPath('categories', [])
        ->assertStructuredContentCount(3, 'flags')
        ->assertDontSee(['Their category', 'Their sub-category', 'Their flag']);
});
