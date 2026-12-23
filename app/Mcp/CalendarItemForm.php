<?php

namespace App\Mcp;

use App\Enums\Firmness;
use App\Enums\TimeType;
use App\Http\Requests\StoreCalendarItemRequest;
use App\Models\User;
use App\Support\LocationSearch;
use App\Support\LocationSearchFailed;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The calendar item form as the MCP tools fill it in, so adding and changing a
 * calendar item from Claude follow the same rules as the app.
 */
class CalendarItemForm
{
    /**
     * The details Claude can give that are the same as the form's. The location
     * is left out, since it is searched for rather than given in full.
     */
    public const FIELDS = ['title', 'date', 'end_date', 'all_day', 'start_time', 'end_time', 'minutes_before', 'minutes_after', 'sub_category_id', 'time_type', 'firmness', 'flag_ids'];

    /**
     * Check the details against the form's own rules, with messages that make
     * sense to Claude where the form's are about choosing from a list.
     *
     * @param  array<string, mixed>  $details
     *
     * @throws ValidationException
     */
    public static function validated(User $user, array $details): StoreCalendarItemRequest
    {
        $form = StoreCalendarItemRequest::create('/', 'POST', $details);
        $form->setUserResolver(fn (): User => $user);

        Validator::validate($details, $form->rules(), [
            ...$form->messages(),
            'date.date_format' => 'The date must be a real day, written as YYYY-MM-DD.',
            'end_date.date_format' => 'The end date must be a real day, written as YYYY-MM-DD.',
            'all_day.boolean' => 'All day must be true or false.',
            'start_time.date_format' => 'The start time must be a real time, written as HH:MM.',
            'end_time.date_format' => 'The end time must be a real time, written as HH:MM.',
            'sub_category_id.integer' => 'The sub-category must be the id of one of the user\'s own, from list-categories-and-flags.',
            'sub_category_id.exists' => 'The sub-category must be the id of one of the user\'s own, from list-categories-and-flags.',
            'time_type.enum' => 'The time type must be one of: '.implode(', ', array_column(TimeType::cases(), 'value')).'.',
            'firmness.enum' => 'The firmness must be one of: '.implode(', ', array_column(Firmness::cases(), 'value')).'.',
            'flag_ids.*' => 'The flags must be a list of the ids of the user\'s own flags, each given once, from list-categories-and-flags.',
        ], $form->attributes());

        return $form;
    }

    /**
     * The form's location fields, filled in with the best match for a place
     * name or address.
     *
     * @param  string  $outcome  what didn't happen when no place is found, such as "nothing was added"
     * @param  string  $instead  what to do without one, such as "add it without a location"
     * @return array{location_name: string, location_address: string, location_latitude: float, location_longitude: float}
     *
     * @throws ValidationException when no place is found, or locations can't be searched for.
     */
    public static function location(LocationSearch $locationSearch, string $query, string $outcome, string $instead): array
    {
        try {
            $location = $locationSearch->search($query)[0] ?? null;
        } catch (LocationSearchFailed $exception) {
            report($exception);

            throw ValidationException::withMessages(['location' => "Location search is not available right now, so {$outcome}. Try again later, or {$instead}."]);
        }

        if ($location === null) {
            throw ValidationException::withMessages(['location' => "No place was found for that location, so {$outcome}. Try its full name or address, or {$instead}."]);
        }

        return [
            'location_name' => $location['name'],
            'location_address' => $location['address'],
            'location_latitude' => $location['latitude'],
            'location_longitude' => $location['longitude'],
        ];
    }

    /**
     * Trim every piece of text, as the app does for its forms.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function trimmed(array $arguments): array
    {
        return array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $arguments);
    }

    /**
     * The details that were given, leaving out any that are empty. An empty
     * list counts as given, since it means none.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function given(array $arguments): array
    {
        return array_filter($arguments, fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * What each choice means, with the name the app shows for it.
     *
     * @param  list<array{value: string, label: string, hint: string}>  $options
     */
    public static function choices(array $options): string
    {
        return implode(' ', array_map(fn (array $option): string => "{$option['value']} ({$option['label']}): {$option['hint']}", $options));
    }
}
