<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import type { InsightsTab } from '@/components/InsightsTabs.vue';
import InsightsTabs, { insightsTabs } from '@/components/InsightsTabs.vue';

// The heading and tab bar every Insights tab shares, with the tab's insights
// in the default slot.
const props = defineProps<{
    current: InsightsTab;
}>();

const label = computed(
    () => insightsTabs.find(({ value }) => value === props.current)?.label,
);
</script>

<template>
    <Head :title="`Insights · ${label}`" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4">
        <Heading
            title="Insights"
            description="How your calendar is set up and how it has grown"
        />

        <InsightsTabs :current="current" />

        <slot />
    </div>
</template>
