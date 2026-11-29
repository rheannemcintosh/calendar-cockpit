<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Plus } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import InsightsBar from '@/components/InsightsBar.vue';
import FirstCalendarItem from '@/components/InsightsFirstCalendarItem.vue';
import InsightsSpreadList from '@/components/InsightsSpreadList.vue';
import { Button } from '@/components/ui/button';
import categoriesRoutes from '@/routes/categories';
import { index } from '@/routes/insights';
import type {
    InsightsCalendarItemSplit,
    InsightsCalendarItemSpread,
    InsightsCategory,
    InsightsFirsts,
    InsightsSubCategoryCount,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Insights',
                href: index(),
            },
        ],
    },
});

const props = defineProps<{
    firsts: InsightsFirsts;
    // Oldest first, each with its sub-categories oldest first.
    categories: InsightsCategory[];
    // Most sub-categories first, ties oldest first.
    subCategorySplit: InsightsSubCategoryCount[];
    // Most calendar items first, ties oldest first.
    calendarItemSplit: InsightsCalendarItemSplit;
    // Every day of the week and month, and every year from the earliest
    // calendar item to the latest.
    calendarItemSpread: InsightsCalendarItemSpread;
}>();

// The most sub-categories any one category has, so each bar is drawn against
// the biggest. At least 1 so a split of all zeroes draws no bars.
const mostSubCategories = computed(() =>
    Math.max(1, ...props.subCategorySplit.map(({ count }) => count)),
);

const subCategoriesLabel = (count: number): string =>
    count === 1 ? '1 sub-category' : `${count} sub-categories`;

// The most calendar items any one category has, including the calendar items
// with no category, so every bar is drawn against the biggest.
const mostCalendarItems = computed(() =>
    Math.max(
        1,
        props.calendarItemSplit.uncategorised,
        ...props.calendarItemSplit.categories.map(({ count }) => count),
    ),
);

const hasCalendarItems = computed(
    () =>
        props.calendarItemSplit.uncategorised > 0 ||
        props.calendarItemSplit.categories.some(({ count }) => count > 0),
);

const calendarItemsLabel = (count: number): string =>
    count === 1 ? '1 calendar item' : `${count} calendar items`;
</script>

<template>
    <Head title="Insights" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-8 p-4">
        <Heading
            title="Insights"
            description="How your calendar is set up and how it has grown"
        />

        <section aria-labelledby="firsts-heading" class="space-y-3">
            <h3 id="firsts-heading" class="font-medium">When it started</h3>

            <dl class="grid gap-3 sm:grid-cols-3">
                <div
                    class="space-y-1 rounded-lg border p-4"
                    data-test="first-category"
                >
                    <dt class="text-muted-foreground text-sm">
                        First category
                    </dt>
                    <template v-if="firsts.category">
                        <dd class="text-lg font-semibold tabular-nums">
                            {{ firsts.category.created }}
                        </dd>
                        <dd class="flex min-w-0 items-center gap-2 text-sm">
                            <span
                                class="size-3 shrink-0 rounded-full border border-black/10 dark:border-white/20"
                                :style="{
                                    backgroundColor: firsts.category.colour,
                                }"
                                aria-hidden="true"
                            />
                            <span class="truncate">
                                {{ firsts.category.name }}
                            </span>
                        </dd>
                    </template>
                    <dd v-else class="text-muted-foreground text-sm">
                        None yet
                    </dd>
                </div>

                <div
                    class="space-y-1 rounded-lg border p-4"
                    data-test="first-sub-category"
                >
                    <dt class="text-muted-foreground text-sm">
                        First sub-category
                    </dt>
                    <template v-if="firsts.subCategory">
                        <dd class="text-lg font-semibold tabular-nums">
                            {{ firsts.subCategory.created }}
                        </dd>
                        <dd class="flex min-w-0 items-center gap-1.5 text-sm">
                            <span class="shrink-0" aria-hidden="true">
                                {{ firsts.subCategory.emoji }}
                            </span>
                            <span class="truncate">
                                {{ firsts.subCategory.name }}
                                <span class="text-muted-foreground">
                                    in {{ firsts.subCategory.categoryName }}
                                </span>
                            </span>
                        </dd>
                    </template>
                    <dd v-else class="text-muted-foreground text-sm">
                        None yet
                    </dd>
                </div>

                <div
                    class="space-y-1 rounded-lg border p-4"
                    data-test="first-calendar-item"
                >
                    <dt class="text-muted-foreground text-sm">
                        First calendar item
                    </dt>
                    <template v-if="firsts.calendarItem">
                        <dd class="text-lg font-semibold tabular-nums">
                            {{ firsts.calendarItem.created }}
                        </dd>
                        <dd class="truncate text-sm">
                            {{ firsts.calendarItem.title }}
                        </dd>
                    </template>
                    <dd v-else class="text-muted-foreground text-sm">
                        None yet
                    </dd>
                </div>
            </dl>
        </section>

        <section aria-labelledby="split-heading" class="space-y-3">
            <div>
                <h3 id="split-heading" class="font-medium">
                    How sub-categories are split across categories
                </h3>
                <p class="text-muted-foreground text-sm">
                    Most sub-categories first
                </p>
            </div>

            <p
                v-if="!subCategorySplit.length"
                class="text-muted-foreground rounded-xl border border-dashed p-8 text-center text-sm"
                data-test="no-split"
            >
                Once you have categories, you'll see how many sub-categories
                each one has here.
            </p>

            <ul v-else class="divide-y rounded-lg border">
                <li
                    v-for="category in subCategorySplit"
                    :key="category.id"
                    class="grid grid-cols-[minmax(0,10rem)_1fr_auto] items-center gap-3 px-4 py-2.5 text-sm sm:grid-cols-[minmax(0,14rem)_1fr_auto]"
                    :title="`${category.name}: ${subCategoriesLabel(category.count)}`"
                    data-test="split-category"
                >
                    <span class="flex min-w-0 items-center gap-2">
                        <span
                            class="size-3 shrink-0 rounded-full border border-black/10 dark:border-white/20"
                            :style="{ backgroundColor: category.colour }"
                            aria-hidden="true"
                        />
                        <span class="truncate">{{ category.name }}</span>
                    </span>
                    <InsightsBar
                        :count="category.count"
                        :most="mostSubCategories"
                    />
                    <span class="text-muted-foreground tabular-nums">
                        <span class="sr-only">{{
                            subCategoriesLabel(category.count)
                        }}</span>
                        <span aria-hidden="true">{{ category.count }}</span>
                    </span>
                </li>
            </ul>
        </section>

        <section aria-labelledby="calendar-items-heading" class="space-y-3">
            <div>
                <h3 id="calendar-items-heading" class="font-medium">
                    How many calendar items are in each category
                </h3>
                <p class="text-muted-foreground text-sm">
                    Most calendar items first
                </p>
            </div>

            <p
                v-if="!hasCalendarItems"
                class="text-muted-foreground rounded-xl border border-dashed p-8 text-center text-sm"
                data-test="no-calendar-item-split"
            >
                Once you have calendar items, you'll see how many are in each
                category here.
            </p>

            <ul v-else class="divide-y rounded-lg border">
                <li
                    v-for="category in calendarItemSplit.categories"
                    :key="category.id"
                    data-test="calendar-item-split-category"
                >
                    <div
                        class="grid grid-cols-[minmax(0,10rem)_1fr_auto] items-center gap-3 px-4 py-2.5 text-sm sm:grid-cols-[minmax(0,14rem)_1fr_auto]"
                        :title="`${category.name}: ${calendarItemsLabel(category.count)}`"
                    >
                        <span class="flex min-w-0 items-center gap-2">
                            <span
                                class="size-3 shrink-0 rounded-full border border-black/10 dark:border-white/20"
                                :style="{ backgroundColor: category.colour }"
                                aria-hidden="true"
                            />
                            <span class="truncate font-medium">
                                {{ category.name }}
                            </span>
                        </span>
                        <InsightsBar
                            :count="category.count"
                            :most="mostCalendarItems"
                        />
                        <span class="text-muted-foreground tabular-nums">
                            <span class="sr-only">{{
                                calendarItemsLabel(category.count)
                            }}</span>
                            <span aria-hidden="true">{{ category.count }}</span>
                        </span>
                    </div>

                    <ul
                        v-if="category.subCategories.length"
                        class="bg-muted/30 divide-y border-t"
                        :aria-label="`Sub-categories in ${category.name}`"
                    >
                        <li
                            v-for="subCategory in category.subCategories"
                            :key="subCategory.id"
                            class="grid grid-cols-[minmax(0,10rem)_1fr_auto] items-center gap-3 px-4 py-2 text-sm sm:grid-cols-[minmax(0,14rem)_1fr_auto]"
                            :title="`${subCategory.name}: ${calendarItemsLabel(subCategory.count)}`"
                            data-test="calendar-item-split-sub-category"
                        >
                            <span
                                class="flex min-w-0 items-center gap-1.5 pl-6"
                            >
                                <span class="shrink-0" aria-hidden="true">
                                    {{ subCategory.emoji }}
                                </span>
                                <span class="truncate">
                                    {{ subCategory.name }}
                                </span>
                            </span>
                            <InsightsBar
                                :count="subCategory.count"
                                :most="mostCalendarItems"
                            />
                            <span class="text-muted-foreground tabular-nums">
                                <span class="sr-only">{{
                                    calendarItemsLabel(subCategory.count)
                                }}</span>
                                <span aria-hidden="true">{{
                                    subCategory.count
                                }}</span>
                            </span>
                        </li>
                    </ul>
                </li>

                <li
                    v-if="calendarItemSplit.uncategorised"
                    class="grid grid-cols-[minmax(0,10rem)_1fr_auto] items-center gap-3 px-4 py-2.5 text-sm sm:grid-cols-[minmax(0,14rem)_1fr_auto]"
                    :title="`No category: ${calendarItemsLabel(calendarItemSplit.uncategorised)}`"
                    data-test="calendar-item-split-uncategorised"
                >
                    <span class="flex min-w-0 items-center gap-2">
                        <span
                            class="size-3 shrink-0 rounded-full border border-dashed border-black/30 dark:border-white/40"
                            aria-hidden="true"
                        />
                        <span class="text-muted-foreground truncate italic">
                            No category
                        </span>
                    </span>
                    <InsightsBar
                        :count="calendarItemSplit.uncategorised"
                        :most="mostCalendarItems"
                    />
                    <span class="text-muted-foreground tabular-nums">
                        <span class="sr-only">{{
                            calendarItemsLabel(calendarItemSplit.uncategorised)
                        }}</span>
                        <span aria-hidden="true">{{
                            calendarItemSplit.uncategorised
                        }}</span>
                    </span>
                </li>
            </ul>
        </section>

        <section aria-labelledby="spread-heading" class="space-y-3">
            <div>
                <h3 id="spread-heading" class="font-medium">
                    How calendar items are spread over time
                </h3>
                <p class="text-muted-foreground text-sm">
                    By the day each calendar item starts
                </p>
            </div>

            <p
                v-if="!calendarItemSpread.years.length"
                class="text-muted-foreground rounded-xl border border-dashed p-8 text-center text-sm"
                data-test="no-spread"
            >
                Once you have calendar items, you'll see how they're spread over
                time here.
            </p>

            <!-- Months is the longest list, so on wider screens it fills the
                right column and Years sits under Days of the week. -->
            <div
                v-else
                class="grid items-start gap-4 sm:grid-cols-2 sm:grid-rows-[auto_1fr]"
            >
                <InsightsSpreadList
                    title="Days of the week"
                    :rows="calendarItemSpread.days"
                    row-test="spread-day"
                />
                <InsightsSpreadList
                    title="Months"
                    :rows="calendarItemSpread.months"
                    row-test="spread-month"
                    class="sm:col-start-2 sm:row-span-2 sm:row-start-1"
                />
                <InsightsSpreadList
                    title="Years"
                    :rows="calendarItemSpread.years"
                    row-test="spread-year"
                    class="sm:col-start-1 sm:row-start-2"
                />
            </div>
        </section>

        <section aria-labelledby="created-heading" class="space-y-3">
            <div>
                <h3 id="created-heading" class="font-medium">
                    When each category and sub-category was created
                </h3>
                <p class="text-muted-foreground text-sm">
                    Oldest first, with the first calendar item created in each
                </p>
            </div>

            <div
                v-if="!categories.length"
                class="flex flex-col items-center gap-4 rounded-xl border border-dashed p-8 text-center"
                data-test="no-categories"
            >
                <p class="text-muted-foreground text-sm">
                    You have no categories yet.
                </p>
                <Button as-child>
                    <Link :href="categoriesRoutes.create()">
                        <Plus />
                        Create a category
                    </Link>
                </Button>
            </div>

            <ul v-else class="divide-y rounded-lg border">
                <li
                    v-for="category in categories"
                    :key="category.id"
                    data-test="created-category"
                >
                    <div class="flex items-start gap-3 px-4 py-2.5">
                        <span
                            class="mt-1.5 size-3 shrink-0 rounded-full border border-black/10 dark:border-white/20"
                            :style="{ backgroundColor: category.colour }"
                            aria-hidden="true"
                        />
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">
                                {{ category.name }}
                            </p>
                            <FirstCalendarItem
                                :calendar-item="category.firstCalendarItem"
                            />
                        </div>
                        <span
                            class="text-muted-foreground shrink-0 pt-0.5 text-sm tabular-nums"
                        >
                            {{ category.created }}
                        </span>
                    </div>

                    <ul
                        v-if="category.subCategories.length"
                        class="bg-muted/30 divide-y border-t"
                        :aria-label="`Sub-categories in ${category.name}`"
                    >
                        <li
                            v-for="subCategory in category.subCategories"
                            :key="subCategory.id"
                            class="flex items-start gap-3 py-2 pr-4 pl-10 text-sm"
                            data-test="created-sub-category"
                        >
                            <span class="shrink-0" aria-hidden="true">
                                {{ subCategory.emoji }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate">
                                    {{ subCategory.name }}
                                </p>
                                <FirstCalendarItem
                                    :calendar-item="
                                        subCategory.firstCalendarItem
                                    "
                                />
                            </div>
                            <span
                                class="text-muted-foreground shrink-0 tabular-nums"
                            >
                                {{ subCategory.created }}
                            </span>
                        </li>
                    </ul>
                </li>
            </ul>
        </section>
    </div>
</template>
