<?php

namespace App\Support;

use App\Models\Category;
use App\Models\SubCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Log;

/**
 * Asks TypeSafe AI's Jev model which of a user's categories a sub-category
 * fits best, with one choice question over their categories.
 */
class CategorySuggester
{
    /**
     * The option Jev picks when none of the categories fit the name.
     */
    public const NONE = 'none';

    /**
     * A choice question takes at most 255 options, and one is "none".
     */
    public const MAX_CATEGORIES = 254;

    /**
     * How many of each category's sub-categories are sent as examples of
     * what is in it.
     */
    public const MAX_SUB_CATEGORIES = 30;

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
     * Suggest which of the user's categories a sub-category belongs in, from
     * its name and, when it has one, its description. Returns null, rather than failing, when there is no API key, the
     * user has no categories, Jev errors or times out, or Jev is not
     * confident enough, so the forms carry on as normal without a suggestion.
     */
    public function suggest(User $user, string $name, ?string $description = null): ?Category
    {
        if (! self::isEnabled()) {
            Log::debug('No TypeSafe API key is set, so no category is suggested. Set TYPESAFE_API_KEY.');

            return null;
        }

        $categories = $user->categories()
            ->with(['subCategories' => fn (HasMany $query) => $query
                ->orderByRaw('lower(name)')
                ->orderBy('id')
                ->limit(self::MAX_SUB_CATEGORIES)])
            ->orderByRaw('lower(name)')
            ->orderBy('id')
            ->limit(self::MAX_CATEGORIES)
            ->get()
            ->keyBy('id');

        if ($categories->isEmpty()) {
            return null;
        }

        // A description is only sent when there is one, so a sub-category or
        // category without one is sent just by its name, as before.
        $answer = $this->jev->choose(
            'category',
            array_filter([
                'sub_category' => $name,
                'sub_category_description' => $description,
            ], fn (?string $value) => $value !== null),
            'Which of these categories in a personal calendar does this new sub-category belong in, given its name and, when the user has written one, its description? Each option is one of the user\'s categories, with the sub-categories already in it and, when the user has written one, a description of what belongs in the category. Choose "none" if the sub-category does not fit any of them, or the name is not meaningful.',
            $categories->map(fn (Category $category): array => array_filter([
                'category' => $category->name,
                'category_description' => $category->description,
                'sub_categories' => $category->subCategories
                    ->map(fn (SubCategory $subCategory): string => $subCategory->name)
                    ->all(),
            ], fn (string|array|null $value) => $value !== null))->all() + [
                self::NONE => 'None of these categories fit the sub-category, or the name is not meaningful',
            ],
        );

        if ($answer === null || ! ctype_digit($answer['choice'])) {
            return null;
        }

        $category = $categories->get((int) $answer['choice']);

        if ($category === null || $answer['confidence'] < config()->float('services.typesafe.category_suggestion_confidence')) {
            return null;
        }

        return $category->withoutRelations();
    }
}
