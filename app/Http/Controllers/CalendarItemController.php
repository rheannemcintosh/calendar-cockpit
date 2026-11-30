<?php

namespace App\Http\Controllers;

use App\Enums\CalendarView;
use App\Enums\Firmness;
use App\Enums\TimeType;
use App\Http\Requests\StoreCalendarItemRequest;
use App\Http\Requests\UpdateCalendarItemRequest;
use App\Models\CalendarItem;
use App\Models\Category;
use App\Models\Flag;
use App\Models\SubCategory;
use App\Support\CalendarItemDay;
use App\Support\CalendarItemHistory;
use App\Support\CalendarItemMonth;
use App\Support\CalendarItemTimeline;
use App\Support\CalendarItemWeek;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CalendarItemController extends Controller
{
    /**
     * Roughly how many earlier calendar items each "Load previous" adds.
     * It is rounded out to whole days, so a day is never half shown.
     */
    private const PREVIOUS_STEP = 20;

    /**
     * Show the user's calendar items from today, in their timezone, onwards, or from an earlier
     * day, such as the one open in the day view or once they have loaded
     * previous ones, grouped by year, week and day.
     */
    public function index(Request $request): Response
    {
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d']]);

        $from = $request->filled('from')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $request->string('from')->toString())
            : $request->user()->today();

        $calendarItems = $request->user()->calendarItems()
            ->where('starts_at', '>=', $from)
            ->with(['subCategory.category', 'flags'])
            ->orderBy('starts_at')
            // An all-day calendar item starts at midnight, before a timed one that also does.
            ->orderByDesc('all_day')
            ->orderBy('id')
            ->get();

        $previous = fn () => $request->user()->calendarItems()->where('starts_at', '<', $from);

        $earliestPrevious = $previous()->orderByDesc('starts_at')->skip(self::PREVIOUS_STEP - 1)->first()->starts_at
            ?? $previous()->orderBy('starts_at')->first()?->starts_at;

        return Inertia::render('calendar-items/Index', [
            'years' => CalendarItemTimeline::group($calendarItems, $request->user()->localTimezone()),
            'from' => $request->filled('from') ? [
                'date' => $from->toDateString(),
                'label' => $from->format('l j F Y'),
            ] : null,
            'previousFrom' => $earliestPrevious?->toDateString(),
            'timeTypes' => TimeType::options(),
            'firmnesses' => Firmness::options(),
        ]);
    }

    /**
     * Show the user's calendar items on one day, today unless another day is
     * given, placed on a timeline of the day to the minute.
     */
    public function day(Request $request, ?string $date = null): Response
    {
        $day = $date === null ? $request->user()->today() : self::dayFrom($date);

        $calendarItems = self::onTimeline($request, $day, $day->addDay());

        return Inertia::render('calendar-items/Day', [
            'date' => $day->toDateString(),
            'label' => $day->format('l j F Y'),
            'previousDate' => $day->subDay()->toDateString(),
            'nextDate' => $day->addDay()->toDateString(),
            'allDayItems' => CalendarItemDay::allDay($calendarItems, $request->user()->localTimezone()),
            'items' => CalendarItemDay::place($calendarItems, $day, $request->user()->localTimezone()),
            'timeTypes' => TimeType::options(),
            'firmnesses' => Firmness::options(),
        ]);
    }

    /**
     * Show the user's calendar items in one week, Sunday to Saturday, placed on
     * a timeline of each day to the minute. The week is this week unless a day
     * in another week is given, and that day is kept so other views open on it.
     */
    public function week(Request $request, ?string $date = null): Response
    {
        $day = $date === null ? $request->user()->today() : self::dayFrom($date);
        $weekStart = CarbonImmutable::instance(CalendarItemTimeline::weekStart($day));
        $weekEnd = $weekStart->addDays(6);

        $calendarItems = self::onTimeline($request, $weekStart, $weekEnd->addDay());

        $range = CalendarItemTimeline::weekRange($weekStart);

        return Inertia::render('calendar-items/Week', [
            'date' => $day->toDateString(),
            'label' => $weekStart->year === $weekEnd->year ? $range.' '.$weekEnd->year : $range,
            'weekNumber' => CalendarItemTimeline::weekNumber($weekStart),
            'previousDate' => $day->subWeek()->toDateString(),
            'nextDate' => $day->addWeek()->toDateString(),
            'days' => CalendarItemWeek::days($calendarItems, $weekStart, $request->user()->localTimezone()),
            'timeTypes' => TimeType::options(),
            'firmnesses' => Firmness::options(),
        ]);
    }

    /**
     * Show the user's calendar items in one month, on a grid of its weeks from
     * Sunday to Saturday, each day with its calendar items in start order. The
     * month is this month unless a month (YYYY-MM) or a day in another month
     * (YYYY-MM-DD) is given. A day given is kept so other views open on it,
     * and a month alone opens on its 1st.
     */
    public function month(Request $request, ?string $date = null): Response
    {
        $day = match (true) {
            $date === null => $request->user()->today(),
            strlen($date) === 7 => self::monthFrom($date),
            default => self::dayFrom($date),
        };

        $gridStart = CalendarItemMonth::gridStart($day);
        $gridEnd = CalendarItemMonth::gridEnd($day);

        $calendarItems = $request->user()->calendarItems()
            ->where('starts_at', '<', $gridEnd->addDay())
            ->where('ends_at', '>', $gridStart)
            ->with(['subCategory.category', 'flags'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        return Inertia::render('calendar-items/Month', [
            'date' => $day->toDateString(),
            'month' => $day->format('Y-m'),
            'label' => $day->format('F Y'),
            'previousDate' => $day->subMonthNoOverflow()->toDateString(),
            'nextDate' => $day->addMonthNoOverflow()->toDateString(),
            'weeks' => CalendarItemMonth::weeks($calendarItems, $day, $request->user()->localTimezone()),
            'timeTypes' => TimeType::options(),
        ]);
    }

    /**
     * Show the form with the user's categories that have sub-categories, and
     * the sub-categories in each one with its default time type, both in
     * alphabetical order, every time type and firmness to choose from, the
     * user's flags in the order they are shown, and whether a location can be
     * searched for, which needs a Mapbox token.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('calendar-items/Create', self::formOptions($request));
    }

    public function store(StoreCalendarItemRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $request->user()->calendarItems()
                ->create($request->calendarItemAttributes())
                ->flags()->attach($request->flagIds());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Calendar item created.')]);

        return to_route('calendar-items.index');
    }

    /**
     * Show the same form as creating a calendar item, filled in with its
     * current details, and the calendar view it was opened from, which saving
     * or cancelling returns to.
     */
    public function edit(Request $request, CalendarItem $calendarItem): Response
    {
        $request->validate(['view' => ['nullable', Rule::enum(CalendarView::class)]]);

        $view = $request->enum('view', CalendarView::class) ?? CalendarView::List;
        $subCategory = $calendarItem->subCategory;

        return Inertia::render('calendar-items/Edit', [
            ...self::formOptions($request),
            'calendarItem' => [
                'id' => $calendarItem->id,
                'title' => $calendarItem->title,
                'allDay' => $calendarItem->all_day,
                'date' => $calendarItem->starts_at->toDateString(),
                // An all-day calendar item ends at the midnight after its last day.
                'endDate' => ($calendarItem->all_day ? $calendarItem->ends_at->subDay() : $calendarItem->ends_at)->toDateString(),
                'startTime' => $calendarItem->all_day ? null : $calendarItem->starts_at->format('H:i'),
                'endTime' => $calendarItem->all_day ? null : $calendarItem->ends_at->format('H:i'),
                'minutesBefore' => $calendarItem->minutes_before,
                'minutesAfter' => $calendarItem->minutes_after,
                'subCategoryId' => $subCategory?->id,
                // An all-day calendar item doesn't show its time type, so made
                // timed again it starts from its sub-category's default.
                'timeType' => ($calendarItem->all_day ? $subCategory->default_time_type ?? TimeType::Exact : $calendarItem->time_type)->value,
                'timeTypeOverridden' => $calendarItem->time_type_overridden,
                'firmness' => $calendarItem->firmness->value,
                'flagIds' => $calendarItem->flags()->pluck('flags.id')->map(fn (mixed $id): int => (int) $id)->values()->all(),
                'location' => $calendarItem->location_name !== null ? [
                    'name' => $calendarItem->location_name,
                    'address' => $calendarItem->location_address ?? '',
                    'latitude' => $calendarItem->location_latitude,
                    'longitude' => $calendarItem->location_longitude,
                ] : null,
            ],
            'view' => $view->value,
            'backUrl' => $view->url($calendarItem->starts_at, $request->user()),
        ]);
    }

    /**
     * Save the calendar item's new details and flags, then return to the
     * calendar view it was edited from, on the day it now starts.
     */
    public function update(UpdateCalendarItemRequest $request, CalendarItem $calendarItem): RedirectResponse
    {
        DB::transaction(function () use ($request, $calendarItem): void {
            $calendarItem->update($request->calendarItemAttributes());
            $calendarItem->flags()->sync($request->flagIds());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Calendar item updated.')]);

        return redirect($request->view()->url($calendarItem->starts_at, $request->user()));
    }

    /**
     * Delete the calendar item, which takes its flags off it, then return to
     * the calendar view it was deleted from, on the day it started.
     */
    public function destroy(Request $request, CalendarItem $calendarItem): RedirectResponse
    {
        $request->validate(['view' => ['nullable', Rule::enum(CalendarView::class)]]);

        $view = $request->enum('view', CalendarView::class) ?? CalendarView::List;

        $calendarItem->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Calendar item deleted.')]);

        return redirect($view->url($calendarItem->starts_at, $request->user()));
    }

    /**
     * Show each change made to the calendar item, newest first, with when it
     * was made in the user's timezone, and the calendar view it was opened
     * from, which going back returns to.
     */
    public function history(Request $request, CalendarItem $calendarItem): Response
    {
        $request->validate(['view' => ['nullable', Rule::enum(CalendarView::class)]]);

        $view = $request->enum('view', CalendarView::class) ?? CalendarView::List;

        return Inertia::render('calendar-items/History', [
            'calendarItem' => [
                'id' => $calendarItem->id,
                'title' => $calendarItem->title,
            ],
            'entries' => CalendarItemHistory::of($calendarItem, $request->user()->localTimezone()),
            'view' => $view->value,
            'backUrl' => $view->url($calendarItem->starts_at, $request->user()),
        ]);
    }

    /**
     * What the create and edit forms offer to choose from.
     *
     * @return array<string, mixed>
     */
    private static function formOptions(Request $request): array
    {
        $categories = $request->user()->categories()
            ->whereHas('subCategories')
            ->with(['subCategories' => fn (HasMany $query) => $query->orderByRaw('lower(name)')->orderBy('id')])
            ->orderByRaw('lower(name)')
            ->orderBy('id')
            ->get();

        return [
            'categories' => $categories->map(fn (Category $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'colour' => $category->colour,
                'subCategories' => $category->subCategories->map(fn (SubCategory $subCategory): array => [
                    'id' => $subCategory->id,
                    'emoji' => $subCategory->emoji,
                    'name' => $subCategory->name,
                    'description' => $subCategory->description,
                    'defaultTimeType' => $subCategory->default_time_type->value,
                ]),
            ]),
            'timeTypes' => TimeType::options(),
            'firmnesses' => Firmness::options(),
            'flags' => $request->user()->flags()->orderBy('id')->get()->map(fn (Flag $flag): array => [
                'id' => $flag->id,
                'name' => $flag->name,
                'icon' => $flag->icon->value,
            ]),
            'locationSearch' => filled(config('services.mapbox.token')),
        ];
    }

    /**
     * The user's calendar items, in start order, that are on a timeline from
     * one moment to another, either themselves or with the time before or
     * after them, which can reach onto it from a day either side.
     *
     * @return Collection<int, CalendarItem>
     */
    private static function onTimeline(Request $request, CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        return $request->user()->calendarItems()
            ->where('starts_at', '<', $until->addMinutes(CalendarItem::MAX_EXTRA_MINUTES))
            ->where('ends_at', '>', $from->subMinutes(CalendarItem::MAX_EXTRA_MINUTES))
            ->with(['subCategory.category', 'flags'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (CalendarItem $calendarItem): bool => $calendarItem->startsWithTimeBefore() < $until && $calendarItem->endsWithTimeAfter() > $from)
            ->values();
    }

    /**
     * The day a YYYY-MM-DD date names, or not found when it is not a real day.
     */
    private static function dayFrom(string $date): CarbonImmutable
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date);

        abort_if($day === null || $day->toDateString() !== $date, 404);

        return $day;
    }

    /**
     * The 1st of the month a YYYY-MM month names, or not found when it is not a real month.
     */
    private static function monthFrom(string $month): CarbonImmutable
    {
        $day = CarbonImmutable::createFromFormat('!Y-m', $month);

        abort_if($day === null || $day->format('Y-m') !== $month, 404);

        return $day;
    }
}
