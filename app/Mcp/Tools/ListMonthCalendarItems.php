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

#[Description('List the calendar items in one month, from the 1st to its last day, in start order, including any that reach into it from the month either side with the time added before or after them.')]
#[IsReadOnly]
#[IsIdempotent]
class ListMonthCalendarItems extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ], [
            'month.date_format' => 'The month must be a real month, written as YYYY-MM.',
        ]);

        /** @var User $user */
        $user = $request->user();

        $monthStart = isset($validated['month'])
            ? CarbonImmutable::createFromFormat('!Y-m', $validated['month'])
            : $user->today()->startOfMonth();

        return Response::structured([
            'month' => $monthStart->format('Y-m'),
            'calendarItems' => CalendarItemDetails::list($user->calendarItemsOnTimeline($monthStart, $monthStart->addMonth())),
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
            'month' => $schema->string()
                ->description('The month to list, as YYYY-MM. Leave it out for this month in the user\'s timezone.'),
        ];
    }
}
