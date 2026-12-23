<?php

namespace App\Actions;

use App\Http\Requests\StoreCalendarItemRequest;
use App\Models\CalendarItem;
use Illuminate\Support\Facades\DB;

class UpdateCalendarItem
{
    /**
     * Save a calendar item's new details and flags, which have already passed
     * the form's checks. It all happens in one transaction, so a failure never
     * leaves it with only some of its changes.
     */
    public function handle(CalendarItem $calendarItem, StoreCalendarItemRequest $details): void
    {
        DB::transaction(function () use ($calendarItem, $details): void {
            $calendarItem->update($details->calendarItemAttributes());
            $calendarItem->flags()->sync($details->flagIds());
        });
    }
}
