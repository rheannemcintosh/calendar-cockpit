<?php

namespace App\Mcp\Tools;

use App\Models\CalendarItem;
use App\Models\Flag;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the calendar items on one day, in start order, including any that reach onto it from a day either side with the time added before or after them.')]
#[IsReadOnly]
#[IsIdempotent]
class ListDayCalendarItems extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'date.date_format' => 'The date must be a real day, written as YYYY-MM-DD.',
        ]);

        /** @var User $user */
        $user = $request->user();

        $day = isset($validated['date'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $validated['date'])
            : $user->today();

        return Response::structured([
            'date' => $day->toDateString(),
            'calendarItems' => $user->calendarItemsOnTimeline($day, $day->addDay())
                ->map(fn (CalendarItem $calendarItem): array => self::calendarItem($calendarItem))
                ->all(),
        ]);
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()
                ->format('date')
                ->description('The day to list, as YYYY-MM-DD. Leave it out for today in the user\'s timezone.'),
        ];
    }

    /**
     * A calendar item as the tool returns it.
     *
     * @return array<string, mixed>
     */
    private static function calendarItem(CalendarItem $calendarItem): array
    {
        return [
            'id' => $calendarItem->id,
            'title' => $calendarItem->title,
            'allDay' => $calendarItem->all_day,
            'startsAt' => $calendarItem->starts_at->format('Y-m-d\TH:i'),
            'endsAt' => $calendarItem->ends_at->format('Y-m-d\TH:i'),
            'minutesBefore' => $calendarItem->minutes_before,
            'minutesAfter' => $calendarItem->minutes_after,
            'timeType' => $calendarItem->time_type->label(),
            'firmness' => $calendarItem->firmness->label(),
            'category' => $calendarItem->subCategory?->category->name,
            'subCategory' => $calendarItem->subCategory ? [
                'name' => $calendarItem->subCategory->name,
                'emoji' => $calendarItem->subCategory->emoji,
            ] : null,
            'flags' => $calendarItem->flags->map(fn (Flag $flag): string => $flag->name)->values()->all(),
            'location' => $calendarItem->location_name !== null ? [
                'name' => $calendarItem->location_name,
                'address' => $calendarItem->location_address,
            ] : null,
        ];
    }
}
