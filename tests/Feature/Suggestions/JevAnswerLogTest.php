<?php

use App\Models\Category;
use App\Models\SubCategory;
use App\Models\User;
use App\Support\EmojiSuggester;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    Http::preventStrayRequests();
    Log::spy();
    config([
        'services.typesafe.key' => 'ts-test-key',
        'services.typesafe.model' => 'jev-latest',
        'services.typesafe.emoji_suggestion_confidence' => 0.4,
        'services.typesafe.category_suggestion_confidence' => 0.4,
        'services.typesafe.sub_category_suggestion_confidence' => 0.4,
    ]);
});

/**
 * Fake Jev answering one question with a choice and confidence.
 */
function fakeJevAnswerFor(string $question, string $choice, float $confidence): void
{
    Http::fake(['https://api.typesafe.ai/v1/systemone' => Http::response([
        'model' => 'jev-1.14.0',
        'answers' => [
            $question => [
                'type' => 'choice',
                'choice' => $choice,
                'confidence' => $confidence,
                'probabilities' => [$choice => $confidence],
            ],
        ],
    ])]);
}

/**
 * Assert Jev's answer to a question was logged, with what was sent and
 * the name of the option it chose.
 *
 * @param  array<string, mixed>  $state
 */
function assertJevAnswerLogged(string $message, string $question, array $state, string $choice, ?string $option, float $confidence): void
{
    Log::shouldHaveReceived('debug')
        ->withArgs(fn (string $logged, array $context) => $logged === $message
            && $context === [
                'question' => $question,
                'state' => $state,
                'choice' => $choice,
                'option' => $option,
                'confidence' => $confidence,
            ])
        ->once();
}

test('an emoji answer is logged with what was sent', function () {
    fakeJevAnswerFor('emoji', '🏃', 0.98);
    $user = User::factory()->create();
    $category = Category::factory()->for($user)->create(['name' => 'Fitness']);

    $this->actingAs($user)
        ->getJson(route('sub-categories.emoji-suggestion', ['name' => 'Running', 'category_id' => $category->id]))
        ->assertExactJson(['emoji' => '🏃']);

    assertJevAnswerLogged(
        'Jev chose 🏃 "Running, jogging or cardio" for the emoji question, with 0.98 confidence.',
        'emoji', ['sub_category' => 'Running', 'category' => 'Fitness'], '🏃', 'Running, jogging or cardio', 0.98,
    );
});

test('an emoji answer is logged with the descriptions that were sent', function () {
    fakeJevAnswerFor('emoji', '🧠', 0.93);
    $user = User::factory()->create();
    $category = Category::factory()->for($user)->create(['name' => 'Health', 'description' => 'Appointments with doctors and specialists']);

    $this->actingAs($user)
        ->getJson(route('sub-categories.emoji-suggestion', [
            'name' => 'Neurology',
            'description' => 'Seeing the neurologist about migraines',
            'category_id' => $category->id,
        ]))
        ->assertExactJson(['emoji' => '🧠']);

    assertJevAnswerLogged(
        'Jev chose 🧠 "The brain: neurology, brain health, thinking, learning or mental work" for the emoji question, with 0.93 confidence.',
        'emoji',
        [
            'sub_category' => 'Neurology',
            'sub_category_description' => 'Seeing the neurologist about migraines',
            'category' => 'Health',
            'category_description' => 'Appointments with doctors and specialists',
        ],
        '🧠',
        'The brain: neurology, brain health, thinking, learning or mental work',
        0.93,
    );
});

test('an emoji answer that is thrown away is still logged', function (string $choice, float $confidence, ?string $option, string $message) {
    fakeJevAnswerFor('emoji', $choice, $confidence);

    $this->actingAs(User::factory()->create())
        ->getJson(route('sub-categories.emoji-suggestion', ['name' => 'Neurology']))
        ->assertExactJson(['emoji' => null]);

    assertJevAnswerLogged($message, 'emoji', ['sub_category' => 'Neurology'], $choice, $option, $confidence);
})->with([
    'not confident enough' => [
        '🧠', 0.31, 'The brain: neurology, brain health, thinking, learning or mental work',
        'Jev chose 🧠 "The brain: neurology, brain health, thinking, learning or mental work" for the emoji question, with 0.31 confidence.',
    ],
    'none fits' => [
        EmojiSuggester::NONE, 0.9, 'None of these emoji fit the sub-category, or the name is not meaningful',
        'Jev chose none "None of these emoji fit the sub-category, or the name is not meaningful" for the emoji question, with 0.9 confidence.',
    ],
    'not one of the options' => [
        '🦄', 1.0, null,
        'Jev chose 🦄, not one of the options, for the emoji question, with 1 confidence.',
    ],
]);

test('a category answer is logged', function () {
    $user = User::factory()->create();
    $fitness = Category::factory()->for($user)->create(['name' => 'Fitness']);
    fakeJevAnswerFor('category', (string) $fitness->id, 0.97);

    $this->actingAs($user)
        ->getJson(route('sub-categories.category-suggestion', ['name' => 'Running']))
        ->assertExactJson(['category_id' => $fitness->id]);

    assertJevAnswerLogged(
        "Jev chose {$fitness->id} \"Fitness\" for the category question, with 0.97 confidence.",
        'category', ['sub_category' => 'Running'], (string) $fitness->id, 'Fitness', 0.97,
    );
});

test('a sub-category answer is logged', function () {
    $user = User::factory()->create();
    $dentist = SubCategory::factory()
        ->for(Category::factory()->for($user)->create(['name' => 'Health']))
        ->create(['name' => 'Dentist']);
    fakeJevAnswerFor('sub_category', (string) $dentist->id, 0.95);

    $this->actingAs($user)
        ->getJson(route('calendar-items.sub-category-suggestion', ['title' => 'Check-up']))
        ->assertExactJson(['sub_category_id' => $dentist->id]);

    Log::shouldHaveReceived('debug')
        ->withArgs(fn (string $message, array $context) => $message === "Jev chose {$dentist->id} \"Health › Dentist\" for the sub_category question, with 0.95 confidence."
            && $context['question'] === 'sub_category'
            && $context['option'] === 'Health › Dentist'
            && $context['choice'] === (string) $dentist->id
            && $context['confidence'] === 0.95)
        ->once();
});

test('an answer that cannot be understood is logged', function () {
    Http::fake(['https://api.typesafe.ai/v1/systemone' => Http::response(['answers' => ['emoji' => ['choice' => '🏃']]])]);

    $this->actingAs(User::factory()->create())
        ->getJson(route('sub-categories.emoji-suggestion', ['name' => 'Running']))
        ->assertExactJson(['emoji' => null]);

    Log::shouldHaveReceived('debug')
        ->withArgs(fn (string $message, array $context) => $message === 'Jev gave an answer to the emoji question that could not be understood.'
            && $context === [
                'question' => 'emoji',
                'state' => ['sub_category' => 'Running'],
                'answer' => ['choice' => '🏃'],
            ])
        ->once();
});

test('nothing is logged as an answer when Jev errors', function () {
    Http::fake(['https://api.typesafe.ai/v1/systemone' => Http::response(['detail' => 'Nope'], 500)]);

    $this->actingAs(User::factory()->create())
        ->getJson(route('sub-categories.emoji-suggestion', ['name' => 'Running']))
        ->assertExactJson(['emoji' => null]);

    Log::shouldNotHaveReceived('debug');
});
