<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { History, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import CalendarItemController from '@/actions/App/Http/Controllers/CalendarItemController';
import CalendarItemFormFields from '@/components/CalendarItemFormFields.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { history, index } from '@/routes/calendar-items';
import type {
    CalendarView,
    CategoryListItem,
    EditableCalendarItem,
    FirmnessOption,
    FlagOption,
    TimeTypeOption,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Calendar items',
                href: index(),
            },
            {
                // The last breadcrumb is not a link, so it needs no URL with
                // the calendar item in it.
                title: 'Edit calendar item',
                href: index(),
            },
        ],
    },
});

const props = defineProps<{
    // The calendar item being changed, as it is now.
    calendarItem: EditableCalendarItem;
    // The same choices as the create calendar item form.
    categories: CategoryListItem[];
    timeTypes: TimeTypeOption[];
    firmnesses: FirmnessOption[];
    flags: FlagOption[];
    locationSearch: boolean;
    // The calendar view it was opened from, which saving returns to.
    view: CalendarView;
    // That view on the day the calendar item starts, which cancelling returns to.
    backUrl: string;
}>();

// Whether the dialog asking to confirm deleting the calendar item is open.
const confirmingDelete = ref(false);
</script>

<template>
    <Head title="Edit calendar item" />

    <div class="mx-auto w-full max-w-3xl p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                title="Edit calendar item"
                description="Change any of its details. Nothing is changed until you save"
            />
            <div class="flex shrink-0 items-center gap-2">
                <Button variant="outline" as-child>
                    <Link
                        :href="
                            history(props.calendarItem.id, {
                                query: { view: props.view },
                            })
                        "
                        data-test="calendar-item-history-link"
                    >
                        <History />
                        History
                    </Link>
                </Button>
                <Button
                    variant="outline"
                    class="text-destructive hover:text-destructive"
                    data-test="delete-calendar-item-button"
                    @click="confirmingDelete = true"
                >
                    <Trash2 />
                    Delete
                </Button>
            </div>
        </div>

        <Form
            v-bind="CalendarItemController.update.form(props.calendarItem.id)"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <input type="hidden" name="view" :value="props.view" />

            <CalendarItemFormFields
                :categories="props.categories"
                :time-types="props.timeTypes"
                :firmnesses="props.firmnesses"
                :flags="props.flags"
                :location-search="props.locationSearch"
                :errors="errors"
                :item="props.calendarItem"
            />

            <div class="flex items-center gap-2">
                <Button
                    :disabled="processing"
                    data-test="update-calendar-item-button"
                >
                    Save changes
                </Button>
                <Button variant="outline" as-child>
                    <Link
                        :href="props.backUrl"
                        data-test="cancel-edit-calendar-item-link"
                    >
                        Cancel
                    </Link>
                </Button>
            </div>
        </Form>

        <Dialog v-model:open="confirmingDelete">
            <DialogContent>
                <Form
                    v-bind="
                        CalendarItemController.destroy.form(
                            props.calendarItem.id,
                        )
                    "
                    class="space-y-6"
                    v-slot="{ processing }"
                    @success="confirmingDelete = false"
                >
                    <input type="hidden" name="view" :value="props.view" />

                    <DialogHeader class="space-y-3">
                        <DialogTitle
                            >Delete {{ props.calendarItem.title }}?</DialogTitle
                        >
                        <DialogDescription data-test="delete-description">
                            This will permanently delete the calendar item. It
                            can't be undone.
                        </DialogDescription>
                    </DialogHeader>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button
                                variant="secondary"
                                data-test="cancel-delete-button"
                                >Cancel</Button
                            >
                        </DialogClose>

                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="processing"
                            data-test="confirm-delete-button"
                        >
                            Delete
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
