<?php

namespace App\Mcp\Tools;

use App\Actions\CreateCalendarItem;
use App\Enums\Firmness;
use App\Enums\TimeType;
use App\Mcp\CalendarItemDetails;
use App\Mcp\CalendarItemForm;
use App\Models\CalendarItem;
use App\Models\SubCategory;
use App\Models\User;
use App\Support\LocationSearch;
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
     * Handle the tool request, filling in what was left out the way the create
     * form does. Everything given is checked before a sub-category is suggested
     * or a location searched for, since both ask other services.
     */
    public function handle(Request $request, CreateCalendarItem $createCalendarItem, SubCategorySuggester $subCategorySuggester, LocationSearch $locationSearch): ResponseFactory
    {
        /** @var User $user */
        $user = $request->user();

        $arguments = CalendarItemForm::given(CalendarItemForm::trimmed($request->all()));

        Validator::validate($arguments, ['location' => ['nullable', 'string', 'max:255']]);

        $details = [
            'time_type' => TimeType::Exact->value,
            'firmness' => Firmness::Confirmed->value,
            ...array_intersect_key($arguments, array_flip(CalendarItemForm::FIELDS)),
        ];

        CalendarItemForm::validated($user, $details);

        if (isset($arguments['location'])) {
            $details = [
                ...$details,
                ...CalendarItemForm::location($locationSearch, $arguments['location'], 'nothing was added', 'add it without a location'),
            ];
        }

        $subCategory = isset($details['sub_category_id'])
            ? SubCategory::whereKey($details['sub_category_id'])->firstOrFail()
            : $subCategorySuggester->suggest($user, $details['title']);

        if ($subCategory !== null) {
            $details['sub_category_id'] = $subCategory->id;
            $details['time_type'] = $arguments['time_type'] ?? $subCategory->default_time_type->value;
        }

        $calendarItem = $createCalendarItem->handle($user, CalendarItemForm::validated($user, $details));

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
                ->description('How to read its times. '.CalendarItemForm::choices(TimeType::options()).' Leave it out unless the user said, to use the sub-category\'s usual one.'),
            'firmness' => $schema->string()
                ->enum(array_column(Firmness::cases(), 'value'))
                ->description('How settled it is. '.CalendarItemForm::choices(Firmness::options()).' Leave it out for confirmed.'),
            'flag_ids' => $schema->array()
                ->items($schema->integer())
                ->unique()
                ->description('The ids of any flags the user mentioned, from list-categories-and-flags.'),
            'location' => $schema->string()
                ->max(255)
                ->description('Where it is, as a place name or address to search for. Include the town, so the right place is found: the best match is saved.'),
        ];
    }
}
