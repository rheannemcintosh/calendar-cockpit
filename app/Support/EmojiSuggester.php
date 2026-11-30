<?php

namespace App\Support;

use App\Models\Category;
use Illuminate\Support\Facades\Log;

/**
 * Asks TypeSafe AI's Jev model which emoji fits a sub-category best, with one
 * choice question over the curated candidates in EmojiSuggestionCandidates.
 */
class EmojiSuggester
{
    /**
     * The option Jev picks when none of the emoji fit the name.
     */
    public const NONE = 'none';

    public function __construct(private readonly Jev $jev) {}

    /**
     * Whether a TypeSafe API key is set, so the forms only ask for
     * suggestions when there can be one.
     */
    public static function isEnabled(): bool
    {
        return Jev::isEnabled();
    }

    /**
     * Suggest an emoji for a sub-category's name, and its description and the
     * category it is in, with that category's description, when there are
     * any. Returns null, rather than failing, when there is no API key, Jev
     * errors or times out, or Jev is not confident enough, so the forms carry
     * on as normal without a suggestion.
     */
    public function suggest(string $name, ?Category $category = null, ?string $description = null): ?string
    {
        if (! self::isEnabled()) {
            Log::debug('No TypeSafe API key is set, so no emoji is suggested. Set TYPESAFE_API_KEY.');

            return null;
        }

        // A description is only sent when there is one, so a sub-category or
        // category without one is sent just by its name, as before.
        $answer = $this->jev->choose(
            'emoji',
            array_filter([
                'sub_category' => $name,
                'sub_category_description' => $description,
                'category' => $category?->name,
                'category_description' => $category?->description,
            ], fn (?string $value): bool => $value !== null && trim($value) !== ''),
            'Which emoji best represents this sub-category of a personal calendar, given its name, the category it belongs to and, when the user has written them, the sub-category\'s and the category\'s descriptions? Choose "none" if no emoji fits the sub-category.',
            [
                ...EmojiSuggestionCandidates::ALL,
                self::NONE => 'None of these emoji fit the sub-category, or the name is not meaningful',
            ],
        );

        if ($answer === null || ! array_key_exists($answer['choice'], EmojiSuggestionCandidates::ALL)) {
            return null;
        }

        if ($answer['confidence'] < config()->float('services.typesafe.emoji_suggestion_confidence')) {
            return null;
        }

        return $answer['choice'];
    }
}
