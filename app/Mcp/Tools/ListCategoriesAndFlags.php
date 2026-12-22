<?php

namespace App\Mcp\Tools;

use App\Models\Category;
use App\Models\Flag;
use App\Models\SubCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the user\'s own categories, the sub-categories in each one, and the flags they can put on a calendar item, with their descriptions, emojis and icons.')]
#[IsReadOnly]
#[IsIdempotent]
class ListCategoriesAndFlags extends Tool
{
    /**
     * Handle the tool request. Categories and sub-categories are in
     * alphabetical order, and flags in the order the app shows them.
     */
    public function handle(Request $request): ResponseFactory
    {
        /** @var User $user */
        $user = $request->user();

        $categories = $user->categories()
            ->with(['subCategories' => fn (HasMany $query) => $query->orderByRaw('lower(name)')->orderBy('id')])
            ->orderByRaw('lower(name)')
            ->orderBy('id')
            ->get();

        return Response::structured([
            'categories' => $categories->map(fn (Category $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'description' => $category->description,
                'subCategories' => $category->subCategories->map(fn (SubCategory $subCategory): array => [
                    'id' => $subCategory->id,
                    'name' => $subCategory->name,
                    'emoji' => $subCategory->emoji,
                    'description' => $subCategory->description,
                ])->all(),
            ])->all(),
            'flags' => $user->flags()->orderBy('id')->get()->map(fn (Flag $flag): array => [
                'id' => $flag->id,
                'name' => $flag->name,
                'icon' => $flag->icon->label(),
            ])->all(),
        ]);
    }
}
