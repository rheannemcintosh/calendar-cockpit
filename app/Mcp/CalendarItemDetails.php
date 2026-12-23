<?php

namespace App\Mcp;

use App\Models\CalendarItem;
use App\Models\Flag;
use Illuminate\Support\Collection;

/**
 * Calendar items as the MCP tools return them, with the same details whichever
 * tool returns them.
 */
class CalendarItemDetails
{
    /**
     * @param  Collection<int, CalendarItem>  $calendarItems
     * @return list<array<string, mixed>>
     */
    public static function list(Collection $calendarItems): array
    {
        return array_values($calendarItems->map(fn (CalendarItem $calendarItem): array => self::of($calendarItem))->all());
    }

    /**
     * @return array<string, mixed>
     */
    public static function of(CalendarItem $calendarItem): array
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
