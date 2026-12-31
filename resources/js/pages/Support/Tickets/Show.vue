<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import AttachmentPicker from '@/components/support/AttachmentPicker.vue';
import AttachmentDownload from '@/components/support/AttachmentDownload.vue';
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Headset,
    Send,
    User,
    CheckCircle2,
    RotateCcw,
} from '@lucide/vue';

interface Attachment {
    id: number;
    original_name: string;
    mime_type: string;
    size_bytes: number;
}

interface Message {
    id: number;
    message: string;
    sender: string | null;
    is_support: boolean;
    created_at: string | null;
    attachments: Attachment[];
}

const props = defineProps<{
    ticket: {
        id: number;
        reference: string;
        subject: string;
        category: string;
        priority: string;
        status: string;
        created_at: string | null;
        resolved_at: string | null;
    };
    messages: {
        data: Message[];
        links: {
            url: string | null;
            label: string;
            active: boolean;
        }[];
    };
    permissions: {
        reply: boolean;
        reopen: boolean;
        close: boolean;
    };
}>();

const baseUrl = `/support/tickets/${props.ticket.id}`;

const breadcrumbs = [
    { title: 'Help & Support', href: '/support/tickets' },
    { title: props.ticket.reference, href: baseUrl },
];

const replyForm = useForm({
    message: '',
    attachments: [] as File[],
});

const attachmentErrors = computed(() =>
    Object.entries(replyForm.errors)
        .filter(
            ([field]) =>
                field === 'attachments' || field.startsWith('attachments.'),
        )
        .map(([, error]) => String(error)),
);
const actionForm = useForm({});

function formatLabel(value: string): string {
    return value
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (char) => char.toUpperCase());
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString() : '-';
}

function submitReply() {
    replyForm.post(`${baseUrl}/reply`, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            replyForm.reset();
            replyForm.clearErrors();
        },
    });
}

function changeStatus(action: 'close' | 'reopen') {
    if (!window.confirm(`Are you sure you want to ${action} this ticket?`)) {
        return;
    }

    actionForm.post(`${baseUrl}/${action}`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="ticket.reference" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <Link
                href="/support/tickets"
                class="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="size-4" />
                Back to My Tickets
            </Link>

            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-muted-foreground">
                        {{ ticket.reference }}
                    </p>

                    <h1 class="mt-1 text-2xl font-semibold">
                        {{ ticket.subject }}
                    </h1>
                </div>

                <span
                    class="rounded-full border bg-muted px-3 py-1 text-sm font-medium"
                >
                    {{ formatLabel(ticket.status) }}
                </span>
            </div>

            <div
                class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_280px]"
            >
                <div class="min-w-0 rounded-xl border bg-card">
                    <div
                        class="flex items-center gap-2 border-b p-4 font-medium"
                    >
                        <Headset class="size-5" />
                        Ticket Conversation
                    </div>

                    <div class="space-y-6 p-4 md:p-6">
                        <div
                            v-for="message in messages.data"
                            :key="message.id"
                            class="flex items-start gap-3"
                            :class="
                                message.is_support ? '' : 'flex-row-reverse'
                            "
                        >
                            <div
                                class="flex size-9 shrink-0 items-center justify-center rounded-full border bg-muted"
                            >
                                <Headset
                                    v-if="message.is_support"
                                    class="size-4"
                                />
                                <User v-else class="size-4" />
                            </div>

                            <div
                                class="max-w-[85%] min-w-0 rounded-xl border p-4"
                                :class="
                                    message.is_support
                                        ? 'bg-card'
                                        : 'bg-muted/60'
                                "
                            >
                                <div class="mb-2 text-xs font-semibold">
                                    {{
                                        message.is_support
                                            ? 'Chipaxia Support'
                                            : 'You'
                                    }}
                                </div>

                                <p
                                    class="text-sm leading-relaxed break-words whitespace-pre-wrap"
                                >
                                    {{ message.message }}
                                </p>

                                <div
                                    v-if="message.attachments.length"
                                    class="mt-3 space-y-1 border-t pt-2"
                                >
                                    <AttachmentDownload
                                        v-for="attachment in message.attachments"
                                        :key="attachment.id"
                                        :attachment="attachment"
                                    />
                                </div>

                                <p class="mt-3 text-xs text-muted-foreground">
                                    {{ formatDate(message.created_at) }}
                                </p>
                            </div>
                        </div>

                        <p
                            v-if="messages.data.length === 0"
                            class="py-8 text-center text-sm text-muted-foreground"
                        >
                            No messages available.
                        </p>
                    </div>

                    <div
                        v-if="messages.links.length > 3"
                        class="flex flex-wrap justify-center gap-2 border-t p-4"
                    >
                        <template
                            v-for="(link, index) in messages.links"
                            :key="index"
                        >
                            <Link
                                v-if="link.url"
                                :href="link.url"
                                class="rounded-md border px-3 py-1.5 text-sm"
                                :class="
                                    link.active
                                        ? 'bg-primary text-primary-foreground'
                                        : ''
                                "
                            >
                                {{
                                    link.label
                                        .replace('&laquo;', '')
                                        .replace('&raquo;', '')
                                }}
                            </Link>
                        </template>
                    </div>

                    <form
                        v-if="permissions.reply"
                        class="space-y-3 border-t p-4"
                        @submit.prevent="submitReply"
                    >
                        <label for="reply" class="block text-sm font-medium">
                            Your Reply
                        </label>

                        <textarea
                            id="reply"
                            v-model="replyForm.message"
                            required
                            maxlength="10000"
                            rows="4"
                            placeholder="Type your reply..."
                            class="w-full resize-y rounded-md border bg-background p-3 text-sm"
                        />

                        <p
                            v-if="replyForm.errors.message"
                            class="text-sm text-red-600"
                        >
                            {{ replyForm.errors.message }}
                        </p>

                        <AttachmentPicker
                            v-model="replyForm.attachments"
                            :disabled="replyForm.processing"
                            :errors="attachmentErrors"
                            :progress="replyForm.progress?.percentage ?? null"
                        />

                        <div class="flex justify-end">
                            <button
                                type="submit"
                                :disabled="
                                    replyForm.processing ||
                                    !replyForm.message.trim()
                                "
                                class="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50"
                            >
                                <Send class="size-4" />
                                {{
                                    replyForm.processing
                                        ? 'Sending...'
                                        : 'Send Reply'
                                }}
                            </button>
                        </div>
                    </form>

                    <div
                        v-else
                        class="border-t bg-muted/30 p-4 text-sm text-muted-foreground"
                    >
                        This ticket is not currently accepting replies. Reopen
                        it if further assistance is required.
                    </div>
                </div>

                <aside class="space-y-4">
                    <div class="rounded-xl border bg-card p-5">
                        <h2 class="mb-4 font-semibold">Ticket Details</h2>

                        <dl class="space-y-4 text-sm">
                            <div>
                                <dt class="text-muted-foreground">Reference</dt>
                                <dd class="mt-1 font-medium">
                                    {{ ticket.reference }}
                                </dd>
                            </div>

                            <div>
                                <dt class="text-muted-foreground">Status</dt>
                                <dd class="mt-1">
                                    {{ formatLabel(ticket.status) }}
                                </dd>
                            </div>

                            <div>
                                <dt class="text-muted-foreground">Category</dt>
                                <dd class="mt-1">
                                    {{ formatLabel(ticket.category) }}
                                </dd>
                            </div>

                            <div>
                                <dt class="text-muted-foreground">Priority</dt>
                                <dd class="mt-1">
                                    {{ formatLabel(ticket.priority) }}
                                </dd>
                            </div>

                            <div>
                                <dt class="text-muted-foreground">Created</dt>
                                <dd class="mt-1">
                                    {{ formatDate(ticket.created_at) }}
                                </dd>
                            </div>

                            <div v-if="ticket.resolved_at">
                                <dt class="text-muted-foreground">Resolved</dt>
                                <dd class="mt-1">
                                    {{ formatDate(ticket.resolved_at) }}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <div
                        v-if="permissions.close || permissions.reopen"
                        class="space-y-3 rounded-xl border bg-card p-5"
                    >
                        <h2 class="font-semibold">Ticket Actions</h2>

                        <button
                            v-if="permissions.close"
                            type="button"
                            :disabled="actionForm.processing"
                            class="flex w-full items-center justify-center gap-2 rounded-md border px-4 py-2 text-sm disabled:opacity-50"
                            @click="changeStatus('close')"
                        >
                            <CheckCircle2 class="size-4" />
                            Close Ticket
                        </button>

                        <button
                            v-if="permissions.reopen"
                            type="button"
                            :disabled="actionForm.processing"
                            class="flex w-full items-center justify-center gap-2 rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50"
                            @click="changeStatus('reopen')"
                        >
                            <RotateCcw class="size-4" />
                            Reopen Ticket
                        </button>

                        <p
                            v-for="(error, field) in actionForm.errors"
                            :key="field"
                            class="text-sm text-red-600"
                        >
                            {{ error }}
                        </p>
                    </div>
                </aside>
            </div>
        </div>
    </AppLayout>
</template>
