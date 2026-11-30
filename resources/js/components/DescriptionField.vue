<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';

// A description box with a character counter. The browser stops typing at
// the limit, so the "too long" message is shown here as soon as someone tries
// to type or paste past it, as well as when the server rejects the save.
const props = defineProps<{
    id: string;
    placeholder?: string;
    error?: string;
}>();

// Attributes such as data-test go on the box, not the wrapper.
defineOptions({ inheritAttrs: false });

const description = defineModel<string>({ default: '' });

const MAX_LENGTH = 255;
const TOO_LONG = `The description cannot be longer than ${MAX_LENGTH} characters.`;

const triedTooMuch = ref(false);

const length = computed(() => description.value.length);
const message = computed(
    () => props.error ?? (triedTooMuch.value ? TOO_LONG : undefined),
);
const counterId = computed(() => `${props.id}-count`);

function onBeforeInput(event: InputEvent): void {
    if (!event.inputType.startsWith('insert')) {
        return;
    }

    const field = event.target as HTMLTextAreaElement;
    const selected = (field.selectionEnd ?? 0) - (field.selectionStart ?? 0);
    const inserted =
        event.inputType === 'insertLineBreak'
            ? 1
            : (event.data ?? event.dataTransfer?.getData('text/plain') ?? '')
                  .length;

    if (field.value.length - selected + inserted > MAX_LENGTH) {
        triedTooMuch.value = true;
    }
}

// Once there is room again, the message goes away.
watch(length, (value) => {
    if (value < MAX_LENGTH) {
        triedTooMuch.value = false;
    }
});
</script>

<template>
    <textarea
        :id="id"
        v-model="description"
        name="description"
        rows="3"
        :maxlength="MAX_LENGTH"
        :placeholder="placeholder"
        class="placeholder:text-muted-foreground selection:bg-primary selection:text-primary-foreground dark:bg-input/30 border-input focus-visible:border-ring focus-visible:ring-ring/50 aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive w-full min-w-0 rounded-md border bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none focus-visible:ring-[3px] md:text-sm"
        :aria-invalid="message ? true : undefined"
        :aria-describedby="counterId"
        v-bind="$attrs"
        @beforeinput="onBeforeInput"
    />
    <div class="flex items-start gap-2">
        <InputError class="flex-1" :message="message" />
        <span
            :id="counterId"
            class="ml-auto shrink-0 text-xs tabular-nums"
            :class="
                message
                    ? 'text-red-600 dark:text-red-500'
                    : 'text-muted-foreground'
            "
            data-test="description-count"
        >
            {{ length }} / {{ MAX_LENGTH }}
        </span>
    </div>
</template>
