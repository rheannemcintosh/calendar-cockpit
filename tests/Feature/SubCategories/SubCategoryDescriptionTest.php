<?php

use App\Models\Category;
use App\Models\SubCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->category = Category::factory()->for($this->user)->create(['name' => 'Work']);
});

/**
 * What the create sub-category form sends, with the given changes.
 *
 * @param  array<string, mixed>  $attributes
 * @return array<string, mixed>
 */
function newSubCategory(Category $category, array $attributes = []): array
{
    return [
        'category_id' => $category->id,
        'emoji' => '💻',
        'name' => 'Deep work',
        'default_time_type' => 'exact',
        ...$attributes,
    ];
}

/**
 * What the edit sub-category form sends, with the given changes.
 *
 * @param  array<string, mixed>  $attributes
 * @return array<string, mixed>
 */
function changedSubCategory(array $attributes = []): array
{
    return [
        'emoji' => '💻',
        'name' => 'Deep work',
        'default_time_type' => 'exact',
        ...$attributes,
    ];
}

test('a description can be saved when creating a sub-category', function () {
    $this->post(route('sub-categories.store'), newSubCategory($this->category, ['description' => 'Focused work with no meetings.']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('categories.index'));

    expect(SubCategory::sole()->description)->toBe('Focused work with no meetings.');
});

test('a description can be saved when editing a sub-category', function () {
    $subCategory = SubCategory::factory()->for($this->category)->create(['emoji' => '💻', 'name' => 'Deep work']);

    $this->put(route('sub-categories.update', $subCategory), changedSubCategory(['description' => 'Focused work with no meetings.']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('categories.index'));

    expect($subCategory->fresh()->description)->toBe('Focused work with no meetings.');
});

test('a description is saved without spaces at either end', function () {
    $this->post(route('sub-categories.store'), newSubCategory($this->category, ['description' => '  Focused work with no meetings. ']))
        ->assertSessionHasNoErrors();

    expect(SubCategory::sole()->description)->toBe('Focused work with no meetings.');
});

test('a description can be 255 characters long', function () {
    $this->post(route('sub-categories.store'), newSubCategory($this->category, ['description' => str_repeat('a', 255)]))
        ->assertSessionHasNoErrors();

    expect(SubCategory::sole()->description)->toBe(str_repeat('a', 255));
});

test('a sub-category can be created without a description', function (array $description) {
    $this->post(route('sub-categories.store'), newSubCategory($this->category, $description))
        ->assertSessionHasNoErrors();

    expect(SubCategory::sole()->description)->toBeNull();
})->with([
    'left out' => [[]],
    'empty' => [['description' => '']],
    'only spaces' => [['description' => '   ']],
]);

test('a sub-category can be edited without a description', function () {
    $subCategory = SubCategory::factory()->for($this->category)->create(['emoji' => '💻', 'name' => 'Deep work']);

    $this->put(route('sub-categories.update', $subCategory), changedSubCategory(['name' => 'Focus time', 'description' => '']))
        ->assertSessionHasNoErrors();

    expect($subCategory->fresh())
        ->name->toBe('Focus time')
        ->description->toBeNull();
});

test('existing sub-categories start with no description', function () {
    // Made the way sub-categories were before descriptions existed, without
    // the model filling anything in.
    DB::table('sub_categories')->insert([
        'category_id' => $this->category->id,
        'emoji' => '💻',
        'name' => 'Deep work',
        'default_time_type' => 'exact',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(SubCategory::sole()->description)->toBeNull();
});

test('clearing a description removes it from the sub-category', function () {
    $subCategory = SubCategory::factory()->for($this->category)->create(['emoji' => '💻', 'name' => 'Deep work', 'description' => 'Focused work with no meetings.']);

    $this->put(route('sub-categories.update', $subCategory), changedSubCategory(['description' => '']))
        ->assertSessionHasNoErrors();

    expect($subCategory->fresh()->description)->toBeNull();
});

test('a description longer than 255 characters is not saved when creating a sub-category', function () {
    $this->post(route('sub-categories.store'), newSubCategory($this->category, ['description' => str_repeat('a', 256)]))
        ->assertSessionHasErrors(['description' => 'The description cannot be longer than 255 characters.']);

    expect(SubCategory::count())->toBe(0);
});

test('a description longer than 255 characters is not saved when editing a sub-category', function () {
    $subCategory = SubCategory::factory()->for($this->category)->create(['emoji' => '💻', 'name' => 'Deep work', 'description' => 'Focused work with no meetings.']);

    $this->put(route('sub-categories.update', $subCategory), changedSubCategory(['emoji' => '📅', 'name' => 'Focus time', 'description' => str_repeat('a', 256)]))
        ->assertSessionHasErrors(['description' => 'The description cannot be longer than 255 characters.']);

    expect($subCategory->fresh())
        ->emoji->toBe('💻')
        ->name->toBe('Deep work')
        ->description->toBe('Focused work with no meetings.');
});

test('the edit sub-category form shows the sub-category\'s description', function () {
    $subCategory = SubCategory::factory()->for($this->category)->create(['description' => 'Focused work with no meetings.']);

    $this->get(route('sub-categories.edit', $subCategory))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('sub-categories/Edit')
            ->where('subCategory.description', 'Focused work with no meetings.'));
});

test('the categories page shows each sub-category\'s description, or none when it has none', function () {
    SubCategory::factory()->for($this->category)->create(['name' => 'Admin']);
    SubCategory::factory()->for($this->category)->create(['name' => 'Deep work', 'description' => 'Focused work with no meetings.']);

    $this->get(route('categories.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('categories/Index')
            ->where('categories.0.subCategories.0.name', 'Admin')
            ->where('categories.0.subCategories.0.description', null)
            ->where('categories.0.subCategories.1.name', 'Deep work')
            ->where('categories.0.subCategories.1.description', 'Focused work with no meetings.'));
});

test('the calendar item forms offer each sub-category with its description, or none when it has none', function () {
    SubCategory::factory()->for($this->category)->create(['name' => 'Admin']);
    $deepWork = SubCategory::factory()->for($this->category)->create(['name' => 'Deep work', 'description' => 'Focused work with no meetings.']);

    $this->get(route('calendar-items.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('categories.0.subCategories.0.name', 'Admin')
            ->where('categories.0.subCategories.0.description', null)
            ->where('categories.0.subCategories.1.name', 'Deep work')
            ->where('categories.0.subCategories.1.description', 'Focused work with no meetings.'));
});

test('a change to the description shows it before and after, after the name', function () {
    $subCategory = SubCategory::factory()->for($this->category)->create(['emoji' => '💻', 'name' => 'Deep work', 'description' => 'Focused work.']);

    $this->put(route('sub-categories.update', $subCategory), changedSubCategory(['emoji' => '📅', 'name' => 'Focus time', 'description' => 'Focused work with no meetings.']))
        ->assertSessionHasNoErrors();

    $this->get(route('sub-categories.history', $subCategory))
        ->assertInertia(fn (Assert $page) => $page
            ->where('entries.0.event', 'updated')
            ->where('entries.0.changes', [
                ['field' => 'name', 'label' => 'Name', 'old' => 'Deep work', 'new' => 'Focus time'],
                ['field' => 'description', 'label' => 'Description', 'old' => 'Focused work.', 'new' => 'Focused work with no meetings.'],
                ['field' => 'emoji', 'label' => 'Emoji', 'old' => '💻', 'new' => '📅'],
            ]));
});

test('adding or clearing a description shows it as having none before or after', function () {
    $subCategory = SubCategory::factory()->for($this->category)->create(['emoji' => '💻', 'name' => 'Deep work']);

    $this->put(route('sub-categories.update', $subCategory), changedSubCategory(['description' => 'Focused work.']));
    $this->put(route('sub-categories.update', $subCategory), changedSubCategory(['description' => '']));

    $this->get(route('sub-categories.history', $subCategory))
        ->assertInertia(fn (Assert $page) => $page
            ->where('entries.0.changes', [
                ['field' => 'description', 'label' => 'Description', 'old' => 'Focused work.', 'new' => null],
            ])
            ->where('entries.1.changes', [
                ['field' => 'description', 'label' => 'Description', 'old' => null, 'new' => 'Focused work.'],
            ]));
});
