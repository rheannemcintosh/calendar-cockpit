<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\AddCalendarItem;
use App\Mcp\Tools\ChangeCalendarItem;
use App\Mcp\Tools\DeleteCalendarItem;
use App\Mcp\Tools\ListCategoriesAndFlags;
use App\Mcp\Tools\ListDayCalendarItems;
use App\Mcp\Tools\ListMonthCalendarItems;
use App\Mcp\Tools\ListWeekCalendarItems;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Calendar Cockpit')]
#[Version('0.1.0')]
#[Instructions(<<<'INSTRUCTIONS'
    Calendar Cockpit is a personal calendar for life outside work. Each calendar
    item can have a sub-category, which belongs to a category, and flags that say
    what kind of commitment it is. Its firmness says how settled it is: Confirmed,
    Tentative or Idea. Its time type says how to read its times: Exact (starts and
    ends at those times), Between (a booked slot it could happen any time in), Set
    aside (time set aside for it) or About (roughly then). Times are the user's own
    local times, with no timezone offset. Weeks run from Sunday to Saturday.

    The categories, sub-categories and flags are the user's own, so use their names
    when talking about the calendar.

    When the user tells you about a plan, add it with add-calendar-item. Ask for a
    title, date or time they haven't given rather than guessing, and look at that
    day first if you aren't sure whether it is already on the calendar.

    When a plan changes, change its calendar item with change-calendar-item rather
    than deleting it and adding another, so its history is kept. When a plan is
    cancelled, delete it with delete-calendar-item, but only once the user has
    confirmed which calendar item to delete, because it can't be undone. If more
    than one could be the one they mean, ask which.
    INSTRUCTIONS)]
class CalendarCockpitServer extends Server
{
    protected array $tools = [
        ListDayCalendarItems::class,
        ListWeekCalendarItems::class,
        ListMonthCalendarItems::class,
        ListCategoriesAndFlags::class,
        AddCalendarItem::class,
        ChangeCalendarItem::class,
        DeleteCalendarItem::class,
    ];

    protected array $resources = [
        //
    ];

    protected array $prompts = [
        //
    ];
}
