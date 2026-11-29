<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, History } from '@lucide/vue';
import { ref } from 'vue';
import SubCategoryController from '@/actions/App/Http/Controllers/SubCategoryController';
import EmojiPicker from '@/components/EmojiPicker.vue';
import CreatedUpdated from '@/components/CreatedUpdated.vue';
import Heading from '@/components/Heading.vue';
import DescriptionField from '@/components/DescriptionField.vue';
import InputError from '@/components/InputError.vue';
import ChoicePicker from '@/components/ChoicePicker.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useEmojiSuggestion } from '@/composables/useEmojiSuggestion';
import categories from '@/routes/categories';
import { history } from '@/routes/sub-categories';
import type {
    CategoryOption,
    EditableSubCategory,
    Timestamps,
    TimeTypeOption,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Categories',
                href: categories.index(),
            },
            {
                // The last breadcrumb is not a link, so it needs no URL with
                // the sub-category in it.
                title: 'Edit sub-category',
                href: categories.index(),
            },
        ],
    },
});

const props = defineProps<{
    // The sub-category being changed, as it is now.
    subCategory: EditableSubCategory;
    // The category it is in, which cannot be changed.
    category: CategoryOption;
    // Every time type, in order, to choose the default from.
    timeTypes: TimeTypeOption[];
    // When it was created and last updated.
    timestamps: Timestamps;
}>();

const name = ref(props.subCategory.name);
const description = ref(props.subCategory.description ?? '');
const emoji = ref(props.subCategory.emoji);
const defaultTimeType = ref(props.subCategory.defaultTimeType);

const {
    loading: suggestingEmoji,
    hint: emojiHint,
    acceptHint: acceptEmojiHint,
    dismissHint: dismissEmojiHint,
} = useEmojiSuggestion(name, description, emoji, props.category.id);
</script>

<template>
    <Head title="Edit sub-category" />

    <div class="mx-auto w-full max-w-3xl p-4">
        <Link
            :href="categories.index()"
            class="text-muted-foreground hover:text-foreground mb-4 inline-flex items-center gap-1.5 text-sm"
            data-test="back-to-categories-link"
        >
            <ArrowLeft class="size-4" />
            Back to categories
        </Link>

        <div class="flex items-start justify-between gap-4">
            <Heading
                title="Edit sub-category"
                description="Change its name, description, emoji or default time type. Calendar items in it show a new emoji or name too"
            />
            <Button variant="outline" as-child>
                <Link
                    :href="history(props.subCategory.id)"
                    data-test="sub-category-history-link"
                >
                    <History />
                    History
                </Link>
            </Button>
        </div>

        <p class="text-muted-foreground -mt-6 mb-8 text-sm">
            <CreatedUpdated :timestamps="props.timestamps" />
        </p>

        <Form
            v-bind="SubCategoryController.update.form(props.subCategory.id)"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <span class="text-sm font-medium">Category</span>
                <div
                    class="bg-muted/50 flex items-center gap-2 rounded-md border px-3 py-2 text-sm"
                    data-test="sub-category-category"
                >
                    <span
                        class="size-3 shrink-0 rounded-full border border-black/10 dark:border-white/20"
                        :style="{ backgroundColor: props.category.colour }"
                        aria-hidden="true"
                    />
                    <span class="truncate">{{ props.category.name }}</span>
                </div>
                <p class="text-muted-foreground text-sm">
                    A sub-category can't be moved to another category.
                </p>
            </div>

            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    v-model="name"
                    name="name"
                    maxlength="50"
                    placeholder="Meetings, Deep work, Admin…"
                    :aria-invalid="errors.name ? true : undefined"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="description">
                    Description
                    <span class="text-muted-foreground font-normal"
                        >(optional)</span
                    >
                </Label>
                <DescriptionField
                    id="description"
                    v-model="description"
                    placeholder="What belongs in this sub-category"
                    :error="errors.description"
                    data-test="sub-category-description"
                />
            </div>

            <div class="grid gap-2">
                <Label for="emoji">Emoji</Label>
                <EmojiPicker
                    id="emoji"
                    v-model="emoji"
                    name="emoji"
                    :invalid="!!errors.emoji"
                    :loading="suggestingEmoji"
                    :hint="emojiHint"
                    @accept-hint="acceptEmojiHint"
                    @dismiss-hint="dismissEmojiHint"
                />
                <InputError :message="errors.emoji" />
            </div>

            <div class="grid gap-2">
                <ChoicePicker
                    v-model="defaultTimeType"
                    name="default_time_type"
                    legend="Default time type"
                    :options="props.timeTypes"
                    :invalid="!!errors.default_time_type"
                />
                <p
                    class="text-muted-foreground text-sm"
                    data-test="default-time-type-note"
                >
                    Only new calendar items start with this time type. Calendar
                    items already in this sub-category keep theirs.
                </p>
                <InputError :message="errors.default_time_type" />
            </div>

            <Button
                :disabled="processing"
                data-test="update-sub-category-button"
            >
                Save changes
            </Button>
        </Form>
    </div>
</template>
