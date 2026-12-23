<?php

namespace App\Mcp\Tools;

use App\Mcp\CalendarItemDetails;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Permanently delete one calendar item from the user\'s calendar. It can\'t be undone, so always tell the user which calendar item it is, with its title and when it is, and get their go-ahead before using this. To move something or change its details, use change-calendar-item instead. Returns the calendar item as it was before it was deleted.')]
#[IsDestructive]
class DeleteCalendarItem extends Tool
{
    /**
     * Handle the tool request. Another user's calendar item gets the same
     * answer as one that doesn't exist, so nobody can tell it does.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate(['id' => ['required', 'integer']]);

        /** @var User $user */
        $user = $request->user();

        $calendarItem = $user->calendarItems()->with(['subCategory.category', 'flags'])->find((int) $validated['id']);

        if ($calendarItem === null) {
            return Response::error('The user has no calendar item with that id, so nothing was deleted. Find its id by listing the day, week or month it is in.');
        }

        $details = CalendarItemDetails::of($calendarItem);

        $calendarItem->delete();

        return Response::structured(['deletedCalendarItem' => $details]);
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()
                ->description('The id of the calendar item to delete, from listing the day, week or month it is in.')
                ->required(),
        ];
    }
}
