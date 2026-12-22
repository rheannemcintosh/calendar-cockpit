<?php

namespace App\Mcp\Tools;

use App\Mcp\CalendarItemDetails;
use App\Models\User;
use App\Support\CalendarItemTimeline;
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

#[Description('List the calendar items in one week, Sunday to Saturday, in start order, including any that reach into it from the week either side with the time added before or after them.')]
#[IsReadOnly]
#[IsIdempotent]
class ListWeekCalendarItems extends Tool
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

        $weekStart = CarbonImmutable::instance(CalendarItemTimeline::weekStart($day));

        return Response::structured([
            'startDate' => $weekStart->toDateString(),
            'endDate' => $weekStart->addDays(6)->toDateString(),
            'calendarItems' => CalendarItemDetails::list($user->calendarItemsOnTimeline($weekStart, $weekStart->addWeek())),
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
                ->description('Any day in the week to list, as YYYY-MM-DD. Leave it out for this week in the user\'s timezone.'),
        ];
    }
}
