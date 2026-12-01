<?php

use App\Http\Controllers\CalendarItemController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CategorySuggestionController;
use App\Http\Controllers\EmojiSuggestionController;
use App\Http\Controllers\FlagController;
use App\Http\Controllers\InsightsController;
use App\Http\Controllers\LocationSearchController;
use App\Http\Controllers\StarterCategoryController;
use App\Http\Controllers\SubCategoryController;
use App\Http\Controllers\SubCategorySuggestionController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::get('calendar-items/day/{date?}', [CalendarItemController::class, 'day'])
        ->where('date', '[0-9]{4}-[0-9]{2}-[0-9]{2}')
        ->name('calendar-items.day');

    Route::get('calendar-items/week/{date?}', [CalendarItemController::class, 'week'])
        ->where('date', '[0-9]{4}-[0-9]{2}-[0-9]{2}')
        ->name('calendar-items.week');

    Route::get('calendar-items/month/{date?}', [CalendarItemController::class, 'month'])
        ->where('date', '[0-9]{4}-[0-9]{2}(-[0-9]{2})?')
        ->name('calendar-items.month');

    Route::get('calendar-items/{calendar_item}/history', [CalendarItemController::class, 'history'])
        ->middleware('can:view,calendar_item')
        ->name('calendar-items.history');

    Route::get('calendar-items/sub-category-suggestion', SubCategorySuggestionController::class)
        ->middleware('throttle:60,1')
        ->name('calendar-items.sub-category-suggestion');

    Route::resource('calendar-items', CalendarItemController::class)
        ->only(['index', 'create', 'store', 'edit', 'update', 'destroy'])
        ->middlewareFor(['edit', 'update'], 'can:update,calendar_item')
        ->middlewareFor('destroy', 'can:delete,calendar_item');

    Route::get('locations/search', LocationSearchController::class)
        ->middleware('throttle:60,1')
        ->name('locations.search');

    Route::post('categories/starter', StarterCategoryController::class)
        ->name('categories.starter');

    Route::get('categories/{category}/history', [CategoryController::class, 'history'])
        ->middleware('can:view,category')
        ->name('categories.history');

    Route::resource('categories', CategoryController::class)
        ->only(['index', 'create', 'store', 'edit', 'update', 'destroy'])
        ->middlewareFor(['edit', 'update'], 'can:update,category')
        ->middlewareFor('destroy', 'can:delete,category');

    Route::get('sub-categories/emoji-suggestion', EmojiSuggestionController::class)
        ->middleware('throttle:60,1')
        ->name('sub-categories.emoji-suggestion');

    Route::get('sub-categories/category-suggestion', CategorySuggestionController::class)
        ->middleware('throttle:60,1')
        ->name('sub-categories.category-suggestion');

    Route::get('sub-categories/{sub_category}/history', [SubCategoryController::class, 'history'])
        ->middleware('can:view,sub_category')
        ->name('sub-categories.history');

    Route::resource('sub-categories', SubCategoryController::class)
        ->only(['create', 'store', 'edit', 'update', 'destroy'])
        ->middlewareFor(['edit', 'update'], 'can:update,sub_category')
        ->middlewareFor('destroy', 'can:delete,sub_category');

    Route::resource('flags', FlagController::class)
        ->only(['index', 'create', 'store', 'edit', 'update', 'destroy'])
        ->middlewareFor(['edit', 'update'], 'can:update,flag')
        ->middlewareFor('destroy', 'can:delete,flag');

    // Each Insights tab is its own page. Insights opens on the first tab.
    Route::redirect('insights', 'insights/firsts')->name('insights.index');
    Route::get('insights/firsts', [InsightsController::class, 'firsts'])->name('insights.firsts');
    Route::get('insights/sub-categories', [InsightsController::class, 'subCategories'])->name('insights.sub-categories');
    Route::get('insights/calendar-items', [InsightsController::class, 'calendarItems'])->name('insights.calendar-items');
    Route::get('insights/over-time', [InsightsController::class, 'overTime'])->name('insights.over-time');
});

require __DIR__.'/settings.php';
