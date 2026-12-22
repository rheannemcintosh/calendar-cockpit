<?php

namespace App\Mcp\Tools;

use App\Mcp\CalendarItemDetails;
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
            'calendarItems' => CalendarItemDetails::list($user->calendarItemsOnTimeline($day, $day->addDay())),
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
}
