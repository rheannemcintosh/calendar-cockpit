<?php

namespace App\Http\Controllers;

use App\Enums\TimeType;
use App\Http\Requests\StoreSubCategoryRequest;
use App\Http\Requests\UpdateSubCategoryRequest;
use App\Models\SubCategory;
use App\Support\SubCategoryHistory;
use App\Support\Timestamps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SubCategoryController extends Controller
{
    /**
     * Show the form with the user's categories in alphabetical order, and the
     * category from the `category` query already chosen when it is theirs.
     */
    public function create(Request $request): Response
    {
        $categories = $request->user()->categories()
            ->orderByRaw('lower(name)')
            ->orderBy('id')
            ->get(['id', 'name', 'colour']);

        return Inertia::render('sub-categories/Create', [
            'categories' => $categories,
            'categoryId' => $categories->firstWhere('id', $request->integer('category'))?->id,
            'timeTypes' => TimeType::options(),
        ]);
    }

    public function store(StoreSubCategoryRequest $request): RedirectResponse
    {
        $request->category()->subCategories()->create($request->subCategoryAttributes());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sub-category created.')]);

        return to_route('categories.index');
    }

    /**
     * Show the form with the sub-category's current emoji, name, description
     * and default time type, the category it is in, which cannot be changed, and when it
     * was created and last updated in the user's timezone.
     */
    public function edit(Request $request, SubCategory $subCategory): Response
    {
        return Inertia::render('sub-categories/Edit', [
            'subCategory' => [
                'id' => $subCategory->id,
                'emoji' => $subCategory->emoji,
                'name' => $subCategory->name,
                'description' => $subCategory->description,
                'defaultTimeType' => $subCategory->default_time_type->value,
            ],
            'category' => $subCategory->category->only(['id', 'name', 'colour']),
            'timeTypes' => TimeType::options(),
            'timestamps' => Timestamps::of($subCategory, $request->user()->localTimezone()),
        ]);
    }

    public function update(UpdateSubCategoryRequest $request, SubCategory $subCategory): RedirectResponse
    {
        $subCategory->update($request->subCategoryAttributes());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sub-category updated.')]);

        return to_route('categories.index');
    }

    /**
     * Show each change made to the sub-category, newest first, with when it
     * was made in the user's timezone.
     */
    public function history(Request $request, SubCategory $subCategory): Response
    {
        return Inertia::render('sub-categories/History', [
            'subCategory' => $subCategory->only(['id', 'emoji', 'name']),
            'entries' => SubCategoryHistory::of($subCategory, $request->user()->localTimezone()),
        ]);
    }

    /**
     * Delete the sub-category, keeping its calendar items as uncategorised.
     */
    public function destroy(SubCategory $subCategory): RedirectResponse
    {
        $subCategory->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sub-category deleted.')]);

        return to_route('categories.index');
    }
}
