<script lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import { CalendarClock, ChartColumn, Flag, FolderTree } from '@lucide/vue';
import {
    calendarItems,
    firsts,
    overTime,
    subCategories,
} from '@/routes/insights';

export type InsightsTab =
    | 'firsts'
    | 'sub-categories'
    | 'calendar-items'
    | 'over-time';

type TabOption = {
    value: InsightsTab;
    label: string;
    icon: LucideIcon;
    href: NonNullable<InertiaLinkProps['href']>;
};

// Every Insights tab, in order. A new insight adds a tab here and a route.
export const insightsTabs: TabOption[] = [
    { value: 'firsts', label: 'Firsts', icon: Flag, href: firsts() },
    {
        value: 'sub-categories',
        label: 'Sub-categories',
        icon: FolderTree,
        href: subCategories(),
    },
    {
        value: 'calendar-items',
        label: 'Calendar items',
        icon: ChartColumn,
        href: calendarItems(),
    },
    {
        value: 'over-time',
        label: 'Over time',
        icon: CalendarClock,
        href: overTime(),
    },
];
</script>

<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{
    current: InsightsTab;
}>();

const option =
    'flex shrink-0 items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors';
</script>

<template>
    <nav
        aria-label="Insights"
        class="bg-muted inline-flex max-w-full gap-1 self-start overflow-x-auto rounded-lg p-1"
        data-test="insights-tabs"
    >
        <template v-for="tab in insightsTabs" :key="tab.value">
            <span
                v-if="tab.value === current"
                :class="[option, 'bg-background text-foreground shadow-xs']"
                aria-current="page"
                :data-test="`insights-tab-${tab.value}`"
            >
                <component :is="tab.icon" class="size-4" aria-hidden="true" />
                {{ tab.label }}
            </span>
            <Link
                v-else
                :href="tab.href"
                :class="[
                    option,
                    'text-muted-foreground hover:bg-background/60 hover:text-foreground focus-visible:ring-ring/50 cursor-pointer outline-none focus-visible:ring-[3px]',
                ]"
                :data-test="`insights-tab-${tab.value}`"
            >
                <component :is="tab.icon" class="size-4" aria-hidden="true" />
                {{ tab.label }}
            </Link>
        </template>
    </nav>
</template>
