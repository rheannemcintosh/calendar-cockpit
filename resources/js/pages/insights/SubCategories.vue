<script setup lang="ts">
import { computed } from 'vue';
import InsightsBar from '@/components/InsightsBar.vue';
import InsightsPage from '@/components/InsightsPage.vue';
import { index, subCategories } from '@/routes/insights';
import type { InsightsSubCategoryCount } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Insights',
                href: index(),
            },
            {
                title: 'Sub-categories',
                href: subCategories(),
            },
        ],
    },
});

const props = defineProps<{
    // Most sub-categories first, ties oldest first.
    subCategorySplit: InsightsSubCategoryCount[];
}>();

// The most sub-categories any one category has, so each bar is drawn against
// the biggest. At least 1 so a split of all zeroes draws no bars.
const mostSubCategories = computed(() =>
    Math.max(1, ...props.subCategorySplit.map(({ count }) => count)),
);

const subCategoriesLabel = (count: number): string =>
    count === 1 ? '1 sub-category' : `${count} sub-categories`;
</script>

<template>
    <InsightsPage current="sub-categories">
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
    </InsightsPage>
</template>
