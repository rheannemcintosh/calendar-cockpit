<script setup lang="ts">
// A bar showing a count against the biggest count it is compared with, which
// fills the bar. A count of 0 leaves the bar empty.
defineProps<{
    count: number;
    // At least 1, so a list of all zeroes draws no bars.
    most: number;
}>();
</script>

<template>
    <span class="bg-muted h-2 rounded-full" aria-hidden="true">
        <span
            v-if="count"
            class="bg-primary block h-full rounded-full"
            :style="{ width: `${(count / most) * 100}%` }"
        />
    </span>
</template>
