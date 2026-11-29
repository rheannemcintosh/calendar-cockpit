<?php

namespace App\Http\Controllers;

use App\Models\CalendarItem;
use App\Models\Category;
use App\Models\SubCategory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Insights tabs, each showing the user one insight about their calendar
 * and loading only what it shows.
 */
class InsightsController extends Controller
{
    /**
     * When the user's first category, sub-category and calendar item were
     * created, and when each category and sub-category was created, oldest
     * first, with the first calendar item created in each one. Dates are in
     * the user's timezone.
     */
    public function firsts(Request $request): Response
    {
        $user = $request->user();
        $timezone = $user->localTimezone();
        $categories = $this->categories($user);

        $firstSubCategory = $categories
            ->flatMap(fn (Category $category) => $category->subCategories)
            ->sortBy([['created_at', 'asc'], ['id', 'asc']])
            ->first();

        $firstCategory = $categories->first();

        $firstCalendarItem = $user->calendarItems()
            ->orderBy('created_at')
            ->orderBy('id')
            ->first();

        // The first calendar item created in each sub-category, keyed by it.
        $firstCalendarItems = $user->calendarItems()
            ->whereNotNull('sub_category_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'title', 'sub_category_id', 'created_at'])
            ->unique('sub_category_id')
            ->keyBy('sub_category_id');

        // The day something was created, e.g. "21 Nov 2026".
        $created = fn (Model $model): string => $model->getAttribute('created_at')->setTimezone($timezone)->format('j M Y');

        $calendarItem = fn (?CalendarItem $calendarItem): ?array => $calendarItem === null ? null : [
            'title' => $calendarItem->title,
            'created' => $created($calendarItem),
        ];

        // The first calendar item created in any of the category's sub-categories.
        $firstInCategory = fn (Category $category): ?CalendarItem => $category->subCategories
            ->map(fn (SubCategory $subCategory): ?CalendarItem => $firstCalendarItems->get($subCategory->id))
            ->filter()
            ->sortBy([['created_at', 'asc'], ['id', 'asc']])
            ->first();

        return Inertia::render('insights/Firsts', [
            'firsts' => [
                'category' => $firstCategory === null ? null : [
                    'name' => $firstCategory->name,
                    'colour' => $firstCategory->colour,
                    'created' => $created($firstCategory),
                ],
                'subCategory' => $firstSubCategory === null ? null : [
                    'emoji' => $firstSubCategory->emoji,
                    'name' => $firstSubCategory->name,
                    'categoryName' => $categories->firstWhere('id', $firstSubCategory->category_id)?->name,
                    'created' => $created($firstSubCategory),
                ],
                'calendarItem' => $calendarItem($firstCalendarItem),
            ],
            'categories' => $categories->map(fn (Category $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'colour' => $category->colour,
                'created' => $created($category),
                'firstCalendarItem' => $calendarItem($firstInCategory($category)),
                'subCategories' => $category->subCategories->map(fn (SubCategory $subCategory): array => [
                    'id' => $subCategory->id,
                    'emoji' => $subCategory->emoji,
                    'name' => $subCategory->name,
                    'created' => $created($subCategory),
                    'firstCalendarItem' => $calendarItem($firstCalendarItems->get($subCategory->id)),
                ]),
            ]),
        ]);
    }

    /**
     * How many sub-categories each category has, most first. Ties keep the
     * oldest category first, as the sort is stable.
     */
    public function subCategories(Request $request): Response
    {
        return Inertia::render('insights/SubCategories', [
            'subCategorySplit' => $this->categories($request->user())
                ->map(fn (Category $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'colour' => $category->colour,
                    'count' => $category->subCategories->count(),
                ])
                ->sortByDesc('count')
                ->values(),
        ]);
    }

    /**
     * How many calendar items are in each category, most first, each with its
     * sub-categories most first, and how many have no sub-category. Ties keep
     * the oldest first, as the sort is stable.
     */
    public function calendarItems(Request $request): Response
    {
        $user = $request->user();

        // How many calendar items are in each sub-category, keyed by it.
        $calendarItemCounts = $user->calendarItems()
            ->whereNotNull('sub_category_id')
            ->groupBy('sub_category_id')
            ->selectRaw('sub_category_id, count(*) as calendar_items')
            ->pluck('calendar_items', 'sub_category_id')
            ->map(fn (mixed $count): int => (int) $count);

        return Inertia::render('insights/CalendarItems', [
            'calendarItemSplit' => [
                'categories' => $this->categories($user)
                    ->map(function (Category $category) use ($calendarItemCounts): array {
                        $subCategories = $category->subCategories
                            ->map(fn (SubCategory $subCategory): array => [
                                'id' => $subCategory->id,
                                'emoji' => $subCategory->emoji,
                                'name' => $subCategory->name,
                                'count' => $calendarItemCounts->get($subCategory->id, 0),
                            ])
                            ->sortByDesc('count')
                            ->values();

                        return [
                            'id' => $category->id,
                            'name' => $category->name,
                            'colour' => $category->colour,
                            'count' => $subCategories->sum('count'),
                            'subCategories' => $subCategories,
                        ];
                    })
                    ->sortByDesc('count')
                    ->values(),
                'uncategorised' => $user->calendarItems()->whereNull('sub_category_id')->count(),
            ],
        ]);
    }

    /**
     * How the user's calendar items are spread across days of the week, months
     * and years.
     */
    public function overTime(Request $request): Response
    {
        // When each calendar item starts, as entered, so already local.
        $startDates = $request->user()->calendarItems()->get(['starts_at'])
            ->map(fn (CalendarItem $calendarItem): CarbonImmutable => $calendarItem->starts_at);

        return Inertia::render('insights/OverTime', [
            'calendarItemSpread' => $this->spread($startDates),
        ]);
    }

    /**
     * The user's categories oldest first, each with its sub-categories oldest
     * first.
     *
     * @return EloquentCollection<int, Category>
     */
    private function categories(User $user): EloquentCollection
    {
        return $user->categories()
            ->with(['subCategories' => fn (HasMany $query) => $query
                ->orderBy('created_at')
                ->orderBy('id'),
            ])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * How many calendar items start on each day of the week, Monday first, in
     * each month, January first, and in each year from the earliest to the
     * latest, with any years between them that have none.
     *
     * @param  Collection<int, CarbonImmutable>  $startDates
     * @return array{days: list<array{label: string, count: int}>, months: list<array{label: string, count: int}>, years: list<array{label: string, count: int}>}
     */
    private function spread(Collection $startDates): array
    {
        $count = fn (callable $key): Collection => $startDates->countBy($key);

        $days = $count(fn (CarbonImmutable $date): int => $date->dayOfWeekIso);
        $months = $count(fn (CarbonImmutable $date): int => $date->month);
        $years = $count(fn (CarbonImmutable $date): int => $date->year);

        // Monday 1 January 2024 starts both a week and a year, so adding to it
        // names each day and month in order.
        $start = CarbonImmutable::create(2024, 1, 1);

        return [
            'days' => array_map(fn (int $day): array => [
                'label' => $start->addDays($day - 1)->format('l'),
                'count' => $days->get($day, 0),
            ], range(1, 7)),
            'months' => array_map(fn (int $month): array => [
                'label' => $start->addMonths($month - 1)->format('F'),
                'count' => $months->get($month, 0),
            ], range(1, 12)),
            'years' => $years->isEmpty() ? [] : array_map(fn (int $year): array => [
                'label' => (string) $year,
                'count' => $years->get($year, 0),
            ], range($years->keys()->min(), $years->keys()->max())),
        ];
    }
}
