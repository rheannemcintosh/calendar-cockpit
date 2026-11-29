// From App\Http\Controllers\InsightsController::index(). Each created date is
// the day it was created, e.g. "21 Nov 2026", in the user's timezone.

// The user's first category, sub-category and calendar item, each null until
// they have one.
export type InsightsFirsts = {
    category: { name: string; colour: string; created: string } | null;
    subCategory: {
        emoji: string;
        name: string;
        categoryName: string;
        created: string;
    } | null;
    calendarItem: InsightsCalendarItem | null;
};

// A calendar item with when it was created.
export type InsightsCalendarItem = { title: string; created: string };

// A sub-category with when it was created, and the first calendar item
// created in it, or null when it has none.
export type InsightsSubCategory = {
    id: number;
    emoji: string;
    name: string;
    created: string;
    firstCalendarItem: InsightsCalendarItem | null;
};

// A category with when it was created, the first calendar item created in
// any of its sub-categories, and its sub-categories oldest first.
export type InsightsCategory = {
    id: number;
    name: string;
    colour: string;
    created: string;
    firstCalendarItem: InsightsCalendarItem | null;
    subCategories: InsightsSubCategory[];
};

// How many sub-categories a category has.
export type InsightsSubCategoryCount = {
    id: number;
    name: string;
    colour: string;
    count: number;
};

// How many calendar items are in a sub-category.
export type InsightsSubCategoryItemCount = {
    id: number;
    emoji: string;
    name: string;
    count: number;
};

// How many calendar items are in a category, with its sub-categories most
// first.
export type InsightsCategoryItemCount = {
    id: number;
    name: string;
    colour: string;
    count: number;
    subCategories: InsightsSubCategoryItemCount[];
};

// How many calendar items are in each category, most first, and how many have
// no sub-category.
export type InsightsCalendarItemSplit = {
    categories: InsightsCategoryItemCount[];
    uncategorised: number;
};
