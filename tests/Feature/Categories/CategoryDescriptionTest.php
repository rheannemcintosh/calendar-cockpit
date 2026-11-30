<?php

use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

test('a description can be saved when creating a category', function () {
    $this->post(route('categories.store'), ['name' => 'Work', 'description' => 'Meetings and focus time.', 'colour' => '#3B82F6'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('categories.index'));

    expect(Category::sole()->description)->toBe('Meetings and focus time.');
});

test('a description can be saved when editing a category', function () {
    $category = Category::factory()->for($this->user)->create(['name' => 'Work', 'colour' => '#3B82F6']);

    $this->put(route('categories.update', $category), ['name' => 'Work', 'description' => 'Meetings and focus time.', 'colour' => '#3B82F6'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('categories.index'));

    expect($category->fresh()->description)->toBe('Meetings and focus time.');
});

test('a description is saved without spaces at either end', function () {
    $this->post(route('categories.store'), ['name' => 'Work', 'description' => '  Meetings and focus time. ', 'colour' => '#3B82F6'])
        ->assertSessionHasNoErrors();

    expect(Category::sole()->description)->toBe('Meetings and focus time.');
});

test('a description can be 255 characters long', function () {
    $this->post(route('categories.store'), ['name' => 'Work', 'description' => str_repeat('a', 255), 'colour' => '#3B82F6'])
        ->assertSessionHasNoErrors();

    expect(Category::sole()->description)->toBe(str_repeat('a', 255));
});

test('a category can be created without a description', function (array $description) {
    $this->post(route('categories.store'), ['name' => 'Work', 'colour' => '#3B82F6', ...$description])
        ->assertSessionHasNoErrors();

    expect(Category::sole()->description)->toBeNull();
})->with([
    'left out' => [[]],
    'empty' => [['description' => '']],
    'only spaces' => [['description' => '   ']],
]);

test('a category can be edited without a description', function () {
    $category = Category::factory()->for($this->user)->create(['name' => 'Work', 'colour' => '#3B82F6']);

    $this->put(route('categories.update', $category), ['name' => 'Family', 'description' => '', 'colour' => '#3B82F6'])
        ->assertSessionHasNoErrors();

    expect($category->fresh())
        ->name->toBe('Family')
        ->description->toBeNull();
});

test('existing categories start with no description', function () {
    // Made the way categories were before descriptions existed, without the
    // model filling anything in.
    DB::table('categories')->insert([
        'user_id' => $this->user->id,
        'name' => 'Work',
        'colour' => '#3B82F6',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(Category::sole()->description)->toBeNull();
});

test('clearing a description removes it from the category', function () {
    $category = Category::factory()->for($this->user)->create(['name' => 'Work', 'description' => 'Meetings and focus time.', 'colour' => '#3B82F6']);

    $this->put(route('categories.update', $category), ['name' => 'Work', 'description' => '', 'colour' => '#3B82F6'])
        ->assertSessionHasNoErrors();

    expect($category->fresh()->description)->toBeNull();
});

test('a description longer than 255 characters is not saved when creating a category', function () {
    $this->post(route('categories.store'), ['name' => 'Work', 'description' => str_repeat('a', 256), 'colour' => '#3B82F6'])
        ->assertSessionHasErrors(['description' => 'The description cannot be longer than 255 characters.']);

    expect(Category::count())->toBe(0);
});

test('a description longer than 255 characters is not saved when editing a category', function () {
    $category = Category::factory()->for($this->user)->create(['name' => 'Work', 'description' => 'Meetings and focus time.', 'colour' => '#3B82F6']);

    $this->put(route('categories.update', $category), ['name' => 'Family', 'description' => str_repeat('a', 256), 'colour' => '#EF4444'])
        ->assertSessionHasErrors(['description' => 'The description cannot be longer than 255 characters.']);

    expect($category->fresh())
        ->name->toBe('Work')
        ->description->toBe('Meetings and focus time.')
        ->colour->toBe('#3B82F6');
});

test('the categories page shows each category\'s description, or none when it has none', function () {
    Category::factory()->for($this->user)->create(['name' => 'Family']);
    Category::factory()->for($this->user)->create(['name' => 'Work', 'description' => 'Meetings and focus time.']);

    $this->get(route('categories.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('categories/Index')
            ->where('categories.0.name', 'Family')
            ->where('categories.0.description', null)
            ->where('categories.1.name', 'Work')
            ->where('categories.1.description', 'Meetings and focus time.'));
});

test('a change to the description shows it before and after, after the name', function () {
    $category = Category::factory()->for($this->user)->create(['name' => 'Work', 'description' => 'Meetings.', 'colour' => '#3B82F6']);

    $this->put(route('categories.update', $category), ['name' => 'Job', 'description' => 'Meetings and focus time.', 'colour' => '#EF4444'])
        ->assertSessionHasNoErrors();

    $this->get(route('categories.history', $category))
        ->assertInertia(fn (Assert $page) => $page
            ->where('entries.0.event', 'updated')
            ->where('entries.0.changes', [
                ['field' => 'name', 'label' => 'Name', 'old' => 'Work', 'new' => 'Job'],
                ['field' => 'description', 'label' => 'Description', 'old' => 'Meetings.', 'new' => 'Meetings and focus time.'],
                ['field' => 'colour', 'label' => 'Colour', 'old' => '#3B82F6', 'new' => '#EF4444'],
            ]));
});

test('adding or clearing a description shows it as having none before or after', function () {
    $category = Category::factory()->for($this->user)->create(['name' => 'Work', 'colour' => '#3B82F6']);

    $this->put(route('categories.update', $category), ['name' => 'Work', 'description' => 'Meetings.', 'colour' => '#3B82F6']);
    $this->put(route('categories.update', $category), ['name' => 'Work', 'description' => '', 'colour' => '#3B82F6']);

    $this->get(route('categories.history', $category))
        ->assertInertia(fn (Assert $page) => $page
            ->where('entries.0.changes', [
                ['field' => 'description', 'label' => 'Description', 'old' => 'Meetings.', 'new' => null],
            ])
            ->where('entries.1.changes', [
                ['field' => 'description', 'label' => 'Description', 'old' => null, 'new' => 'Meetings.'],
            ]));
});
