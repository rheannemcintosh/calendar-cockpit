<script setup lang="ts">
import { computed } from 'vue';
import InsightsBar from '@/components/InsightsBar.vue';
import type { InsightsSpreadRow } from '@/types';

// One list of how calendar items are spread over time, such as days of the
// week, with each row's bar drawn against the busiest row in the list.
const props = defineProps<{
    title: string;
    rows: InsightsSpreadRow[];
    // Names each list item for tests, e.g. "spread-day".
    rowTest: string;
}>();

const most = computed(() =>
    Math.max(1, ...props.rows.map(({ count }) => count)),
);

const calendarItemsLabel = (count: number): string =>
    count === 1 ? '1 calendar item' : `${count} calendar items`;

const headingId = computed(() => `${props.rowTest}-heading`);
</script>

<template>
    <div class="space-y-2">
        <h4 :id="headingId" class="text-muted-foreground text-sm font-medium">
            {{ title }}
        </h4>
        <ul :aria-labelledby="headingId" class="divide-y rounded-lg border">
            <li
                v-for="row in rows"
                :key="row.label"
                class="grid grid-cols-[6rem_1fr_auto] items-center gap-3 px-4 py-2 text-sm"
                :title="`${row.label}: ${calendarItemsLabel(row.count)}`"
                :data-test="rowTest"
            >
                <span class="truncate">{{ row.label }}</span>
                <InsightsBar :count="row.count" :most="most" />
                <span class="text-muted-foreground tabular-nums">
                    <span class="sr-only">{{
                        calendarItemsLabel(row.count)
                    }}</span>
                    <span aria-hidden="true">{{ row.count }}</span>
                </span>
            </li>
        </ul>
    </div>
</template>
