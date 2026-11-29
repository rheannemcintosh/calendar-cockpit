<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// Each tab's route, page and the props it loads. Each tab loads only its own.
$tabs = [
    'firsts' => ['insights.firsts', 'insights/Firsts', ['firsts', 'categories']],
    'sub-categories' => ['insights.sub-categories', 'insights/SubCategories', ['subCategorySplit']],
    'calendar-items' => ['insights.calendar-items', 'insights/CalendarItems', ['calendarItemSplit']],
    'over-time' => ['insights.over-time', 'insights/OverTime', ['calendarItemSpread']],
];

$allProps = array_merge(...array_column($tabs, 2));

test('insights opens on the firsts tab', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('insights.index'))
        ->assertRedirect(route('insights.firsts'));
});

test('guests are sent to the login page from insights', function () {
    $this->get(route('insights.index'))->assertRedirect(route('login'));
});

test('guests are sent to the login page from each insights tab', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with(array_map(fn (array $tab): array => [$tab[0]], $tabs));

test('each insights tab is its own page and loads only what it shows', function (string $route, string $component, array $props) use ($allProps) {
    $this->actingAs(User::factory()->create())
        ->get(route($route))
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($component, $props, $allProps) {
            $page->component($component);

            foreach ($props as $prop) {
                $page->has($prop);
            }

            foreach (array_diff($allProps, $props) as $prop) {
                $page->missing($prop);
            }
        });
})->with($tabs);
