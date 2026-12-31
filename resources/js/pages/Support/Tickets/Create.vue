<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import AttachmentPicker from '@/components/support/AttachmentPicker.vue';
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Headset, ArrowLeft, Send } from '@lucide/vue';

defineProps<{
    categories: string[];
    priorities: string[];
}>();

const breadcrumbs = [
    { title: 'Help & Support', href: '/support/tickets' },
    { title: 'Create Ticket', href: '/support/tickets/create' },
];

const form = useForm({
    subject: '',
    category: 'technical',
    priority: 'normal',
    message: '',
    attachments: [] as File[],
});

const attachmentErrors = computed(() =>
    Object.entries(form.errors)
        .filter(
            ([field]) =>
                field === 'attachments' || field.startsWith('attachments.'),
        )
        .map(([, error]) => String(error)),
);

function formatLabel(value: string): string {
    return value
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (char) => char.toUpperCase());
}

function submit() {
    form.post('/support/tickets', {
        preserveScroll: true,
        forceFormData: true,
    });
}
</script>

<template>
    <Head title="Create Support Ticket" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
            <Link
                href="/support/tickets"
                class="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="size-4" />
                Back to My Tickets
            </Link>

            <div>
                <h1 class="flex items-center gap-2 text-2xl font-semibold">
                    <Headset class="size-6" />
                    Create Support Ticket
                </h1>

                <p class="mt-2 text-sm text-muted-foreground">
                    Tell us how we can help you. Our support team will review
                    your request.
                </p>
            </div>

            <form
                class="space-y-6 rounded-xl border bg-card p-5 md:p-6"
                @submit.prevent="submit"
            >
                <div>
                    <label for="subject" class="mb-2 block text-sm font-medium">
                        Subject *
                    </label>

                    <input
                        id="subject"
                        v-model="form.subject"
                        required
                        maxlength="200"
                        placeholder="Briefly describe your issue"
                        class="w-full rounded-md border bg-background p-3 text-sm"
                    />

                    <p
                        v-if="form.errors.subject"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ form.errors.subject }}
                    </p>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label
                            for="category"
                            class="mb-2 block text-sm font-medium"
                        >
                            Category *
                        </label>

                        <select
                            id="category"
                            v-model="form.category"
                            required
                            class="w-full rounded-md border bg-background p-3 text-sm"
                        >
                            <option
                                v-for="category in categories"
                                :key="category"
                                :value="category"
                            >
                                {{ formatLabel(category) }}
                            </option>
                        </select>

                        <p
                            v-if="form.errors.category"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ form.errors.category }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="priority"
                            class="mb-2 block text-sm font-medium"
                        >
                            Priority *
                        </label>

                        <select
                            id="priority"
                            v-model="form.priority"
                            required
                            class="w-full rounded-md border bg-background p-3 text-sm"
                        >
                            <option
                                v-for="priority in priorities"
                                :key="priority"
                                :value="priority"
                            >
                                {{ formatLabel(priority) }}
                            </option>
                        </select>

                        <p
                            v-if="form.errors.priority"
                            class="mt-1 text-sm text-red-600"
                        >
                            {{ form.errors.priority }}
                        </p>
                    </div>
                </div>

                <div>
                    <label for="message" class="mb-2 block text-sm font-medium">
                        Description *
                    </label>

                    <textarea
                        id="message"
                        v-model="form.message"
                        required
                        maxlength="10000"
                        rows="8"
                        placeholder="Describe your issue and include relevant RFQ, quotation or order references."
                        class="w-full resize-y rounded-md border bg-background p-3 text-sm"
                    />

                    <div class="mt-1 text-right text-xs text-muted-foreground">
                        {{ form.message.length }} / 10000
                    </div>

                    <p
                        v-if="form.errors.message"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ form.errors.message }}
                    </p>
                </div>

                <AttachmentPicker
                    v-model="form.attachments"
                    :disabled="form.processing"
                    :errors="attachmentErrors"
                    :progress="form.progress?.percentage ?? null"
                />

                <div
                    class="rounded-lg border bg-muted/30 p-4 text-sm text-muted-foreground"
                >
                    Do not include passwords, authentication codes, or sensitive
                    payment credentials in your ticket.
                </div>

                <div class="flex flex-wrap justify-end gap-3">
                    <Link
                        href="/support/tickets"
                        class="rounded-md border px-4 py-2 text-sm"
                    >
                        Cancel
                    </Link>

                    <button
                        type="submit"
                        :disabled="
                            form.processing ||
                            !form.subject.trim() ||
                            !form.message.trim()
                        "
                        class="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                    >
                        <Send class="size-4" />
                        {{
                            form.processing ? 'Submitting...' : 'Submit Ticket'
                        }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
