<?php

use App\Mcp\Servers\CalendarCockpitServer;
use App\Mcp\Tools\DeleteCalendarItem;
use App\Models\CalendarItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->user = User::factory()->create();
});

test('the calendar item is deleted, with its flags taken off it, and nothing else is', function () {
    $calendarItem = CalendarItem::factory()->for($this->user)->create(['title' => 'Check-up']);
    $calendarItem->flags()->attach($this->user->flags()->firstOrFail());
    $kept = CalendarItem::factory()->for($this->user)->create();

    CalendarCockpitServer::actingAs($this->user)
        ->tool(DeleteCalendarItem::class, ['id' => $calendarItem->id])
        ->assertOk()
        ->assertStructuredContentPath('deletedCalendarItem.id', $calendarItem->id)
        ->assertStructuredContentPath('deletedCalendarItem.title', 'Check-up');

    expect(CalendarItem::sole()->is($kept))->toBeTrue()
        ->and(DB::table('calendar_item_flag')->count())->toBe(0);
});

test('another user\'s calendar item is refused, just like one that does not exist', function () {
    $theirs = CalendarItem::factory()->for(User::factory())->create();

    foreach ([$theirs->id, $theirs->id + 1] as $id) {
        CalendarCockpitServer::actingAs($this->user)
            ->tool(DeleteCalendarItem::class, ['id' => $id])
            ->assertHasErrors(['The user has no calendar item with that id, so nothing was deleted.']);
    }

    expect($theirs->fresh())->not->toBeNull();
});

test('nothing is deleted without an id', function (array $arguments) {
    CalendarItem::factory()->for($this->user)->create();

    CalendarCockpitServer::actingAs($this->user)->tool(DeleteCalendarItem::class, $arguments)->assertHasErrors();

    expect(CalendarItem::count())->toBe(1);
})->with([[[]], [['id' => 'Check-up']]]);
