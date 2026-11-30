<?php

namespace App\Http\Controllers;

use App\Support\CategorySuggester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategorySuggestionController extends Controller
{
    /**
     * Suggest which of the user's categories a sub-category belongs in, from
     * its name and optional description, or null when there is no suggestion.
     */
    public function __invoke(Request $request, CategorySuggester $categorySuggester): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'name.required' => __('Please enter a name.'),
            'name.max' => __('The name cannot be longer than 50 characters.'),
            'description.max' => __('The description cannot be longer than 255 characters.'),
        ]);

        return response()->json([
            'category_id' => $categorySuggester->suggest(
                $request->user(),
                $request->string('name')->toString(),
                $request->filled('description') ? $request->string('description')->toString() : null,
            )?->id,
        ]);
    }
}
