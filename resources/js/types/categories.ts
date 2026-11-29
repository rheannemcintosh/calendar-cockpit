// A category as listed on the create sub-category form.

export type CategoryOption = {
    id: number;
    name: string;
    colour: string;
};

import type { HistoryEntry } from './history';
import type { TimeTypeValue } from './time-types';

// A category as shown on the edit category form, with its description or
// null when it has none.
export type EditableCategory = CategoryOption & {
    description: string | null;
};

// A sub-category as listed under its category on the categories page.
export type SubCategoryListItem = {
    id: number;
    emoji: string;
    name: string;
};

// A sub-category with its description, or null when it has none.
export type DescribedSubCategory = SubCategoryListItem & {
    description: string | null;
};

// A sub-category as shown on the edit sub-category form, with its
// description or null when it has none.
export type EditableSubCategory = DescribedSubCategory & {
    defaultTimeType: TimeTypeValue;
};

// A sub-category as offered on the create calendar item form, with its
// description or null when it has none, and the time type new calendar items
// in it start with.
export type SubCategoryOption = DescribedSubCategory & {
    defaultTimeType: TimeTypeValue;
};

// A category as offered on the create calendar item form, with its
// sub-categories in alphabetical order.
export type CategoryListItem = CategoryOption & {
    subCategories: SubCategoryOption[];
};

// A sub-category on the categories page, with its description or null when
// it has none, and how many calendar items use it.
export type ManagedSubCategory = DescribedSubCategory & {
    defaultTimeTypeLabel: string;
    calendarItemsCount: number;
};

// A category on the categories page, with its description or null when it
// has none, and how many calendar items are in it through its sub-categories.
export type ManagedCategory = EditableCategory & {
    calendarItemsCount: number;
    subCategories: ManagedSubCategory[];
};

// A change made to a category, or it being created, from
// App\Support\CategoryHistory::of(). A colour is its hex code.
export type CategoryHistoryEntry = HistoryEntry;

// A change made to a sub-category, or it being created, from
// App\Support\SubCategoryHistory::of(). A category shows its name, even once
// it has been deleted, and a default time type its label.
export type SubCategoryHistoryEntry = HistoryEntry;
