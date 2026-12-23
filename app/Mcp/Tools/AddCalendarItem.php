<?php

namespace App\Mcp\Tools;

use App\Actions\CreateCalendarItem;
use App\Enums\Firmness;
use App\Enums\TimeType;
use App\Http\Requests\StoreCalendarItemRequest;
use App\Mcp\CalendarItemDetails;
use App\Models\CalendarItem;
use App\Models\SubCategory;
use App\Models\User;
use App\Support\LocationSearch;
use App\Support\LocationSearchFailed;
use App\Support\SubCategorySuggester;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Add one calendar item to the user\'s calendar. It needs a title, a date and, unless it is all day, a start and end time. Ask the user for any of those they have not given. If any detail is refused, nothing is added. Returns the calendar item as it was saved, so tell the user about anything chosen for them, such as its sub-category or the exact location found.')]
#[IsDestructive(false)]
class AddCalendarItem extends Tool
{
    /**
     * The details Claude can give that are the same as the create form's. The
     * location is left out, since it is searched for rather than given in full.
     */
    private const FORM_FIELDS = ['title', 'date', 'end_date', 'all_day', 'start_time', 'end_time', 'minutes_before', 'minutes_after', 'sub_category_id', 'time_type', 'firmness', 'flag_ids'];

    /**
     * Handle the tool request, filling in what was left out the way the create
     * form does. Everything given is checked before a sub-category is suggested
     * or a location searched for, since both ask other services.
     */
    public function handle(Request $request, CreateCalendarItem $createCalendarItem, SubCategorySuggester $subCategorySuggester, LocationSearch $locationSearch): Response|ResponseFactory
    {
        /** @var User $user */
        $user = $request->user();

        $arguments = array_filter(self::trimmed($request->all()), fn (mixed $value): bool => $value !== null && $value !== '');

        Validator::validate($arguments, ['location' => ['nullable', 'string', 'max:255']]);

        $details = [
            'time_type' => TimeType::Exact->value,
            'firmness' => Firmness::Confirmed->value,
            ...array_intersect_key($arguments, array_flip(self::FORM_FIELDS)),
        ];

        self::validated($user, $details);

        if (isset($arguments['location'])) {
            try {
                $location = $locationSearch->search($arguments['location'])[0] ?? null;
            } catch (LocationSearchFailed $exception) {
                report($exception);

                return Response::error('Location search is not available right now, so nothing was added. Try again later, or add it without a location.');
            }

            if ($location === null) {
                return Response::error('No place was found for that location, so nothing was added. Try its full name or address, or add it without a location.');
            }

            $details = [
                ...$details,
                'location_name' => $location['name'],
                'location_address' => $location['address'],
                'location_latitude' => $location['latitude'],
                'location_longitude' => $location['longitude'],
            ];
        }

        $subCategory = isset($details['sub_category_id'])
            ? SubCategory::whereKey($details['sub_category_id'])->firstOrFail()
            : $subCategorySuggester->suggest($user, $details['title']);

        if ($subCategory !== null) {
            $details['sub_category_id'] = $subCategory->id;
            $details['time_type'] = $arguments['time_type'] ?? $subCategory->default_time_type->value;
        }

        $calendarItem = $createCalendarItem->handle($user, self::validated($user, $details));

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
            'title' => $schema->string()
                ->max(255)
                ->description('What the calendar item is, such as "Dentist".')
                ->required(),
            'date' => $schema->string()
                ->format('date')
                ->description('The day it starts, as YYYY-MM-DD, in the user\'s own timezone.')
                ->required(),
            'end_date' => $schema->string()
                ->format('date')
                ->description('The day it ends, as YYYY-MM-DD. Leave it out if it ends on the day it starts. Something that runs past midnight ends on the next day.'),
            'all_day' => $schema->boolean()
                ->description('Whether it lasts all day, with no times. Leave it out if it has times.'),
            'start_time' => $schema->string()
                ->description('When it starts, as HH:MM on the 24-hour clock, in the user\'s local time. Needed unless it is all day.'),
            'end_time' => $schema->string()
                ->description('When it ends, as HH:MM on the 24-hour clock, in the user\'s local time. Needed unless it is all day.'),
            'minutes_before' => $schema->integer()
                ->min(0)
                ->max(CalendarItem::MAX_EXTRA_MINUTES)
                ->description('Extra minutes to keep free before it, such as for travel, without changing its own times. Not for all-day items.'),
            'minutes_after' => $schema->integer()
                ->min(0)
                ->max(CalendarItem::MAX_EXTRA_MINUTES)
                ->description('Extra minutes to keep free after it, without changing its own times. Not for all-day items.'),
            'sub_category_id' => $schema->integer()
                ->description('The id of the sub-category the user said it belongs in, from list-categories-and-flags. Leave it out if they didn\'t say, and the best fit for the title is used, if there is one.'),
            'time_type' => $schema->string()
                ->enum(array_column(TimeType::cases(), 'value'))
                ->description('How to read its times. '.self::choices(TimeType::options()).' Leave it out unless the user said, to use the sub-category\'s usual one.'),
            'firmness' => $schema->string()
                ->enum(array_column(Firmness::cases(), 'value'))
                ->description('How settled it is. '.self::choices(Firmness::options()).' Leave it out for confirmed.'),
            'flag_ids' => $schema->array()
                ->items($schema->integer())
                ->unique()
                ->description('The ids of any flags the user mentioned, from list-categories-and-flags.'),
            'location' => $schema->string()
                ->max(255)
                ->description('Where it is, as a place name or address to search for. Include the town, so the right place is found: the best match is saved.'),
        ];
    }

    /**
     * Check the details against the create form's own rules, with messages that
     * make sense to Claude where the form's are about choosing from a list.
     *
     * @param  array<string, mixed>  $details
     */
    private static function validated(User $user, array $details): StoreCalendarItemRequest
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
     * Trim every piece of text, as the app does for its forms.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private static function trimmed(array $arguments): array
    {
        return array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $arguments);
    }

    /**
     * What each choice means, with the name the app shows for it.
     *
     * @param  list<array{value: string, label: string, hint: string}>  $options
     */
    private static function choices(array $options): string
    {
        return implode(' ', array_map(fn (array $option): string => "{$option['value']} ({$option['label']}): {$option['hint']}", $options));
    }
}
