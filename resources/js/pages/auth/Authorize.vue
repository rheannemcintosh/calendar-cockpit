<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { approve, deny } from '@/routes/passport/authorizations';

defineOptions({
    layout: {
        title: 'Approve access',
        description: 'An app is asking to use your account.',
    },
});

defineProps<{
    client: { id: string; name: string };
    redirectHost: string;
    email: string;
    scopes: string[];
    authToken: string;
}>();
</script>

<template>
    <Head title="Approve access" />

    <div class="space-y-6">
        <div class="space-y-4 rounded-lg border p-4 text-sm">
            <p>
                <span class="font-medium">{{ client.name }}</span> will be able
                to:
            </p>
            <ul class="list-disc space-y-1 pl-5">
                <li v-for="scope in scopes" :key="scope">{{ scope }}</li>
            </ul>
            <p class="text-muted-foreground">
                You're signed in as {{ email }}. You'll be sent back to
                <span class="text-foreground font-medium break-all">{{
                    redirectHost
                }}</span
                >.
            </p>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <Form
                v-bind="deny.form()"
                :transform="() => ({ auth_token: authToken })"
                v-slot="{ processing }"
            >
                <Button
                    type="submit"
                    variant="outline"
                    class="w-full"
                    :disabled="processing"
                    data-test="deny-button"
                >
                    <Spinner v-if="processing" />
                    Cancel
                </Button>
            </Form>

            <Form
                v-bind="approve.form()"
                :transform="() => ({ auth_token: authToken })"
                v-slot="{ processing }"
            >
                <Button
                    type="submit"
                    class="w-full"
                    :disabled="processing"
                    data-test="approve-button"
                >
                    <Spinner v-if="processing" />
                    Approve
                </Button>
            </Form>
        </div>
    </div>
</template>
