<script setup lang="ts">
import InsightsPage from '@/components/InsightsPage.vue';
import InsightsSpreadList from '@/components/InsightsSpreadList.vue';
import { index, overTime } from '@/routes/insights';
import type { InsightsCalendarItemSpread } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Insights',
                href: index(),
            },
            {
                title: 'Over time',
                href: overTime(),
            },
        ],
    },
});

defineProps<{
    // Every day of the week and month, and every year from the earliest
    // calendar item to the latest.
    calendarItemSpread: InsightsCalendarItemSpread;
}>();
</script>

<template>
    <InsightsPage current="over-time">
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
    </InsightsPage>
</template>
