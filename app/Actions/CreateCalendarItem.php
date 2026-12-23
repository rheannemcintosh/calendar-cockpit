<?php

namespace App\Actions;

use App\Http\Requests\StoreCalendarItemRequest;
use App\Models\CalendarItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateCalendarItem
{
    /**
     * Create a calendar item for the user, with its flags, from details that
     * have already passed the create form's checks. It all happens in one
     * transaction, so a failure never leaves one without its flags.
     */
    public function handle(User $user, StoreCalendarItemRequest $details): CalendarItem
    {
        return DB::transaction(function () use ($user, $details): CalendarItem {
            $calendarItem = $user->calendarItems()->create($details->calendarItemAttributes());
            $calendarItem->flags()->attach($details->flagIds());

            return $calendarItem;
        });
    }
}
