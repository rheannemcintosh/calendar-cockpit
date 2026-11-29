<script setup lang="ts">
import { computed } from 'vue';
import InsightsBar from '@/components/InsightsBar.vue';
import InsightsPage from '@/components/InsightsPage.vue';
import { calendarItems, index } from '@/routes/insights';
import type { InsightsCalendarItemSplit } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Insights',
                href: index(),
            },
            {
                title: 'Calendar items',
                href: calendarItems(),
            },
        ],
    },
});

const props = defineProps<{
    // Most calendar items first, ties oldest first.
    calendarItemSplit: InsightsCalendarItemSplit;
}>();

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
    <InsightsPage current="calendar-items">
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
    </InsightsPage>
</template>
