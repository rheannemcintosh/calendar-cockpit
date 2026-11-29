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
 * Assert Jev's answer to a question was logged, with what was sent.
 *
 * @param  array<string, mixed>  $state
 */
function assertJevAnswerLogged(string $question, array $state, string $choice, float $confidence): void
{
    Log::shouldHaveReceived('debug')
        ->withArgs(fn (string $message, array $context) => $message === "Jev chose {$choice} ({$confidence}) for the {$question} question."
            && $context === [
                'question' => $question,
                'state' => $state,
                'choice' => $choice,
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

    assertJevAnswerLogged('emoji', ['sub_category' => 'Running', 'category' => 'Fitness'], '🏃', 0.98);
});

test('an emoji answer that is thrown away is still logged', function (string $choice, float $confidence) {
    fakeJevAnswerFor('emoji', $choice, $confidence);

    $this->actingAs(User::factory()->create())
        ->getJson(route('sub-categories.emoji-suggestion', ['name' => 'Neurology']))
        ->assertExactJson(['emoji' => null]);

    assertJevAnswerLogged('emoji', ['sub_category' => 'Neurology'], $choice, $confidence);
})->with([
    'not confident enough' => ['🧠', 0.31],
    'none fits' => [EmojiSuggester::NONE, 0.9],
    'not one of the options' => ['🦄', 1.0],
]);

test('a category answer is logged', function () {
    $user = User::factory()->create();
    $fitness = Category::factory()->for($user)->create(['name' => 'Fitness']);
    fakeJevAnswerFor('category', (string) $fitness->id, 0.97);

    $this->actingAs($user)
        ->getJson(route('sub-categories.category-suggestion', ['name' => 'Running']))
        ->assertExactJson(['category_id' => $fitness->id]);

    assertJevAnswerLogged('category', ['sub_category' => 'Running'], (string) $fitness->id, 0.97);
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
        ->withArgs(fn (string $message, array $context) => $message === "Jev chose {$dentist->id} (0.95) for the sub_category question."
            && $context['question'] === 'sub_category'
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
