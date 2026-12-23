<?php

namespace App\Mcp\Tools;

use App\Actions\UpdateCalendarItem;
use App\Enums\Firmness;
use App\Enums\TimeType;
use App\Mcp\CalendarItemDetails;
use App\Mcp\CalendarItemForm;
use App\Models\CalendarItem;
use App\Models\SubCategory;
use App\Models\User;
use App\Support\LocationSearch;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Description('Change one calendar item on the user\'s calendar, such as moving it to another day or time. Give its id and only the details to change: everything left out stays as it is, and moving its start keeps how long it lasts. If any detail is refused, nothing is changed. Returns the calendar item as it was saved, so tell the user about anything that changed as a result, such as when it now ends.')]
#[IsDestructive]
#[IsIdempotent]
class ChangeCalendarItem extends Tool
{
    /**
     * Handle the tool request, starting from the calendar item's current
     * details, as the edit form does. Everything given is checked before a
     * location is searched for, since that asks another service.
     */
    public function handle(Request $request, UpdateCalendarItem $updateCalendarItem, LocationSearch $locationSearch): Response|ResponseFactory
    {
        /** @var User $user */
        $user = $request->user();

        $arguments = CalendarItemForm::trimmed($request->all());

        Validator::validate($arguments, [
            'id' => ['required', 'integer'],
            'location' => ['nullable', 'string', 'max:255'],
        ]);

        // Another user's calendar item gets the same answer as one that doesn't
        // exist, so nobody can tell it does.
        $calendarItem = $user->calendarItems()->with(['subCategory', 'flags'])->find((int) $arguments['id']);

        if ($calendarItem === null) {
            return Response::error('The user has no calendar item with that id, so nothing was changed. Find its id by listing the day, week or month it is in.');
        }

        $given = CalendarItemForm::given(Arr::only($arguments, [...CalendarItemForm::FIELDS, 'location']));

        // Only these two can be taken off by giving them empty.
        $removed = array_filter(['sub_category_id', 'location'], fn (string $field): bool => array_key_exists($field, $arguments) && ! isset($given[$field]));

        if ($given === [] && $removed === []) {
            return Response::error('Nothing to change was given, so nothing was changed. Give at least one detail to change.');
        }

        $details = [
            ...self::currentDetails($calendarItem),
            ...Arr::except($given, 'location'),
            ...self::when($calendarItem, $given),
        ];

        if (in_array('sub_category_id', $removed, true)) {
            $details['sub_category_id'] = null;
        }

        CalendarItemForm::validated($user, $details);

        if (! isset($given['time_type'])) {
            $details['time_type'] = self::timeType($calendarItem, $details['sub_category_id'])->value;
        }

        if (isset($given['location'])) {
            $details = [
                ...$details,
                ...CalendarItemForm::location($locationSearch, $given['location'], 'nothing was changed', 'leave the location out to keep it as it is'),
            ];
        } elseif (in_array('location', $removed, true)) {
            $details['location_name'] = null;
        }

        $updateCalendarItem->handle($calendarItem, CalendarItemForm::validated($user, $details));

        return Response::structured([
            'calendarItem' => CalendarItemDetails::of($calendarItem->load(['subCategory.category', 'flags'])),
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
            'id' => $schema->integer()
                ->description('The id of the calendar item to change, from listing the day, week or month it is in.')
                ->required(),
            'title' => $schema->string()
                ->max(255)
                ->description('What the calendar item is, such as "Dentist".'),
            'date' => $schema->string()
                ->format('date')
                ->description('The day it starts, as YYYY-MM-DD, in the user\'s own timezone. Given without an end date, the end moves with it.'),
            'end_date' => $schema->string()
                ->format('date')
                ->description('The day it ends, as YYYY-MM-DD. Only needed to change how many days it runs over. Something that runs past midnight ends on the next day.'),
            'all_day' => $schema->boolean()
                ->description('Whether it lasts all day, with no times. To give an all-day calendar item times, give its start and end times.'),
            'start_time' => $schema->string()
                ->description('When it starts, as HH:MM on the 24-hour clock, in the user\'s local time. Given without an end time or end date, it lasts as long as it did before.'),
            'end_time' => $schema->string()
                ->description('When it ends, as HH:MM on the 24-hour clock, in the user\'s local time.'),
            'minutes_before' => $schema->integer()
                ->min(0)
                ->max(CalendarItem::MAX_EXTRA_MINUTES)
                ->description('Extra minutes to keep free before it, such as for travel, without changing its own times. 0 for none. Not for all-day items.'),
            'minutes_after' => $schema->integer()
                ->min(0)
                ->max(CalendarItem::MAX_EXTRA_MINUTES)
                ->description('Extra minutes to keep free after it, without changing its own times. 0 for none. Not for all-day items.'),
            'sub_category_id' => $schema->integer()
                ->nullable()
                ->description('The id of the sub-category to move it to, from list-categories-and-flags. Null takes it out of its sub-category, so leave it out to keep it.'),
            'time_type' => $schema->string()
                ->enum(array_column(TimeType::cases(), 'value'))
                ->description('How to read its times. '.CalendarItemForm::choices(TimeType::options()).' Not for all-day items.'),
            'firmness' => $schema->string()
                ->enum(array_column(Firmness::cases(), 'value'))
                ->description('How settled it is. '.CalendarItemForm::choices(Firmness::options())),
            'flag_ids' => $schema->array()
                ->items($schema->integer())
                ->unique()
                ->description('The ids of every flag it should have, from list-categories-and-flags. They replace the flags it has now, so include any to keep. An empty list takes them all off.'),
            'location' => $schema->string()
                ->nullable()
                ->max(255)
                ->description('Where it is, as a place name or address to search for. Include the town, so the right place is found: the best match is saved. Null takes the location off, so leave it out to keep it.'),
        ];
    }

    /**
     * The calendar item's details as the edit form starts with them, apart from
     * when it is.
     *
     * @return array<string, mixed>
     */
    private static function currentDetails(CalendarItem $calendarItem): array
    {
        return [
            'title' => $calendarItem->title,
            'minutes_before' => $calendarItem->minutes_before,
            'minutes_after' => $calendarItem->minutes_after,
            'sub_category_id' => $calendarItem->sub_category_id,
            'time_type' => $calendarItem->time_type->value,
            'firmness' => $calendarItem->firmness->value,
            'flag_ids' => $calendarItem->flags->modelKeys(),
            'location_name' => $calendarItem->location_name,
            'location_address' => $calendarItem->location_address,
            'location_latitude' => $calendarItem->location_latitude,
            'location_longitude' => $calendarItem->location_longitude,
        ];
    }

    /**
     * When the calendar item is once changed. The form shows both ends to
     * choose from, but Claude may only give the one that was mentioned, so the
     * other is worked out from how long the calendar item lasts now. Anything
     * that isn't a real day or time is left for the form's rules to refuse.
     *
     * @param  array<string, mixed>  $given
     * @return array<string, mixed>
     */
    private static function when(CalendarItem $calendarItem, array $given): array
    {
        $start = $calendarItem->starts_at;
        $end = $calendarItem->ends_at;

        // Times given for an all-day calendar item mean it no longer is one.
        $allDay = $given['all_day'] ?? ($calendarItem->all_day && ! isset($given['start_time']) && ! isset($given['end_time']));
        $isAllDay = filter_var($allDay, FILTER_VALIDATE_BOOL);

        // Ending at midnight, the last day it covers is the one before.
        $lastDay = $calendarItem->all_day || $isAllDay ? $end->subSecond() : $end;
        $days = (int) $start->startOfDay()->diffInDays($lastDay->startOfDay());

        $when = [
            'all_day' => $allDay,
            'date' => $given['date'] ?? $start->toDateString(),
            'start_time' => $given['start_time'] ?? ($calendarItem->all_day ? null : $start->format('H:i')),
            'end_time' => $given['end_time'] ?? ($calendarItem->all_day ? null : $end->format('H:i')),
        ];

        if (isset($given['end_date'])) {
            return [...$when, 'end_date' => $given['end_date']];
        }

        if (Validator::make($when, ['date' => ['date_format:Y-m-d'], 'start_time' => ['nullable', 'date_format:H:i,H:i:s'], 'end_time' => ['nullable', 'date_format:H:i,H:i:s']])->fails()) {
            return $when;
        }

        $day = CarbonImmutable::parse($when['date']);

        if (! $isAllDay && ! $calendarItem->all_day) {
            if (isset($given['start_time']) && ! isset($given['end_time'])) {
                $newEnd = CarbonImmutable::parse("{$when['date']} {$when['start_time']}")->addSeconds((int) $start->diffInSeconds($end));

                return [...$when, 'end_date' => $newEnd->toDateString(), 'end_time' => $newEnd->format('H:i')];
            }

            // Something that ran past midnight ends on the day it starts once
            // its new times fit in one day, rather than a whole day later.
            if (isset($given['end_time']) && $start->diffInHours($end) < 24 && CarbonImmutable::parse($when['end_time'])->gt(CarbonImmutable::parse($when['start_time']))) {
                $days = 0;
            }
        }

        return [...$when, 'end_date' => $day->addDays($days)->toDateString()];
    }

    /**
     * The time type when none is given, as the edit form works it out: the
     * sub-category's default when that is newly chosen, unless the user chose
     * the time type themself. An all-day calendar item doesn't show its time
     * type, so it always starts from the default.
     */
    private static function timeType(CalendarItem $calendarItem, mixed $subCategoryId): TimeType
    {
        $subCategory = $subCategoryId === null ? null : SubCategory::whereKey($subCategoryId)->firstOrFail();

        if ($calendarItem->all_day) {
            return $subCategory->default_time_type ?? TimeType::Exact;
        }

        if ($subCategory === null || $calendarItem->time_type_overridden || $subCategory->id === $calendarItem->sub_category_id) {
            return $calendarItem->time_type;
        }

        return $subCategory->default_time_type;
    }
}
