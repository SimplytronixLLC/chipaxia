<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AttachmentPicker from '@/components/support/AttachmentPicker.vue';
import AttachmentDownload from '@/components/support/AttachmentDownload.vue';
import { ArrowLeft, Headset, User, Send, Lock, Clock } from '@lucide/vue';

interface Administrator {
    id: number;
    name: string;
}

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
    is_internal: boolean;
    created_at: string | null;
    attachments: Attachment[];
}

interface TicketEvent {
    id: number;
    event: string;
    actor: string | null;
    metadata: Record<string, unknown> | null;
    created_at: string | null;
}

interface Pagination<T> {
    data: T[];
    links: {
        url: string | null;
        label: string;
        active: boolean;
    }[];
}

const props = defineProps<{
    ticket: {
        id: number;
        reference: string;
        subject: string;
        category: string;
        priority: string;
        status: string;
        user: {
            id: number;
            name: string;
            email: string;
            account_type: string;
            account_status: string;
        } | null;
        assignee: Administrator | null;
        assigned_to: number | null;
        created_at: string | null;
        resolved_at: string | null;
        closed_at: string | null;
    };
    messages: Pagination<Message>;
    events: Pagination<TicketEvent>;
    administrators: Administrator[];
    statuses: string[];
    priorities: string[];
    permissions: {
        reply: boolean;
        internal_note: boolean;
    };
}>();

const baseUrl = computed(() => `/admin/support/${props.ticket.id}`);

const replyMode = ref<'public' | 'internal'>(
    props.permissions.reply ? 'public' : 'internal',
);

const publicReplyForm = useForm({
    message: '',
    attachments: [] as File[],
});

const internalNoteForm = useForm({
    message: '',
    attachments: [] as File[],
});

const replyForm = computed(() =>
    replyMode.value === 'internal' ? internalNoteForm : publicReplyForm,
);

const submitting = computed(
    () => publicReplyForm.processing || internalNoteForm.processing,
);

const attachmentErrors = computed(() =>
    Object.entries(replyForm.value.errors)
        .filter(
            ([field]) =>
                field === 'attachments' || field.startsWith('attachments.'),
        )
        .map(([, error]) => String(error)),
);

const statusForm = useForm({
    status: props.ticket.status,
});

const priorityForm = useForm({
    priority: props.ticket.priority,
});

const assignmentForm = useForm({
    assigned_to: props.ticket.assigned_to as number | null,
});

const transitions: Record<string, string[]> = {
    open: ['in_progress', 'awaiting_user', 'resolved'],
    in_progress: ['awaiting_user', 'resolved'],
    awaiting_user: ['in_progress', 'resolved'],
    resolved: ['closed', 'reopened'],
    closed: ['reopened'],
    reopened: ['in_progress', 'awaiting_user', 'resolved'],
};

const availableStatuses = computed(() =>
    [props.ticket.status, ...(transitions[props.ticket.status] ?? [])].filter(
        (status) => props.statuses.includes(status),
    ),
);

const canSubmit = computed(() =>
    replyMode.value === 'internal'
        ? props.permissions.internal_note
        : props.permissions.reply,
);

const orderedMessages = computed(() => [...props.messages.data].reverse());

function label(value: string) {
    return value
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (char) => char.toUpperCase());
}

function formatDate(value: string | null) {
    return value ? new Date(value).toLocaleString() : '-';
}

function paginationLabel(value: string) {
    return value.replace('&laquo;', '<').replace('&raquo;', '>');
}

function submitReply() {
    if (!canSubmit.value || submitting.value) {
        return;
    }

    const isInternal = replyMode.value === 'internal';

    const form = isInternal ? internalNoteForm : publicReplyForm;

    if (!form.message.trim()) {
        return;
    }

    if (!isInternal && !props.permissions.reply) {
        return;
    }

    if (isInternal && !props.permissions.internal_note) {
        return;
    }

    if (
        !isInternal &&
        !window.confirm(
            'Send this public reply and its attachments to the customer?',
        )
    ) {
        return;
    }

    const endpoint = isInternal ? 'note' : 'reply';

    form.post(`${baseUrl.value}/${endpoint}`, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            form.reset();
            form.clearErrors();
        },
    });
}

function updateStatus() {
    if (statusForm.status === props.ticket.status) return;

    if (
        ['resolved', 'closed'].includes(statusForm.status) &&
        !window.confirm(`Mark this ticket as ${label(statusForm.status)}?`)
    ) {
        return;
    }

    statusForm.post(`${baseUrl.value}/status`, {
        preserveScroll: true,
        onSuccess: () => {
            if (!props.permissions.reply) {
                replyMode.value = 'internal';
            }
        },
    });
}

function updatePriority() {
    priorityForm.post(`${baseUrl.value}/priority`, {
        preserveScroll: true,
    });
}

function updateAssignment() {
    assignmentForm.post(`${baseUrl.value}/assign`, {
        preserveScroll: true,
    });
}

function statusClass(status: string) {
    const classes: Record<string, string> = {
        open: 'bg-blue-100 text-blue-800',
        reopened: 'bg-orange-100 text-orange-800',
        in_progress: 'bg-indigo-100 text-indigo-800',
        awaiting_user: 'bg-amber-100 text-amber-800',
        resolved: 'bg-emerald-100 text-emerald-800',
        closed: 'bg-slate-100 text-slate-700',
    };

    return classes[status] ?? classes.open;
}
</script>

<template>
    <Head :title="`${ticket.reference} - Support Ticket`" />

    <AdminLayout>
        <template #title> Support Ticket Details </template>

        <template #actions>
            <Link
                href="/admin/support"
                class="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm hover:bg-slate-50"
            >
                <ArrowLeft class="size-4" />
                Back to Tickets
            </Link>
        </template>

        <div class="space-y-6">
            <div class="rounded-xl border bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="text-sm font-semibold text-blue-700">
                            {{ ticket.reference }}
                        </p>

                        <h2 class="mt-2 text-2xl font-bold">
                            {{ ticket.subject }}
                        </h2>

                        <p class="mt-2 text-sm text-slate-500">
                            {{ label(ticket.category) }}
                            &middot; Created {{ formatDate(ticket.created_at) }}
                        </p>
                    </div>

                    <span
                        class="rounded-full px-3 py-1 text-sm font-semibold"
                        :class="statusClass(ticket.status)"
                    >
                        {{ label(ticket.status) }}
                    </span>
                </div>
            </div>

            <div
                class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_320px]"
            >
                <div class="min-w-0 space-y-6">
                    <section
                        class="overflow-hidden rounded-xl border bg-white shadow-sm"
                    >
                        <div class="border-b px-5 py-4">
                            <h3 class="font-semibold">Conversation</h3>

                            <p class="mt-1 text-xs text-slate-500">
                                Public replies and private administrative notes.
                            </p>
                        </div>

                        <div class="space-y-5 p-5">
                            <div
                                v-for="message in orderedMessages"
                                :key="message.id"
                                class="flex gap-3"
                                :class="
                                    message.is_support && !message.is_internal
                                        ? 'flex-row-reverse'
                                        : ''
                                "
                            >
                                <div
                                    class="flex size-9 shrink-0 items-center justify-center rounded-full"
                                    :class="
                                        message.is_internal
                                            ? 'bg-amber-100 text-amber-800'
                                            : message.is_support
                                              ? 'bg-slate-900 text-white'
                                              : 'bg-blue-100 text-blue-700'
                                    "
                                >
                                    <Lock
                                        v-if="message.is_internal"
                                        class="size-4"
                                    />

                                    <Headset
                                        v-else-if="message.is_support"
                                        class="size-4"
                                    />

                                    <User v-else class="size-4" />
                                </div>

                                <div
                                    class="max-w-[85%] min-w-0 rounded-xl border p-4"
                                    :class="
                                        message.is_internal
                                            ? 'border-amber-300 bg-amber-50'
                                            : message.is_support
                                              ? 'border-blue-200 bg-blue-50'
                                              : 'border-slate-200 bg-slate-50'
                                    "
                                >
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <span class="text-sm font-semibold">
                                            {{
                                                message.sender ?? 'Unknown user'
                                            }}
                                        </span>

                                        <span
                                            v-if="message.is_internal"
                                            class="rounded bg-amber-200 px-2 py-0.5 text-xs font-semibold text-amber-900"
                                        >
                                            Internal Note
                                        </span>

                                        <span
                                            v-else-if="message.is_support"
                                            class="text-xs text-blue-700"
                                        >
                                            Support
                                        </span>
                                    </div>

                                    <p
                                        class="mt-2 text-sm break-words whitespace-pre-wrap"
                                    >
                                        {{ message.message }}
                                    </p>

                                    <div
                                        v-if="message.attachments.length"
                                        class="mt-3 space-y-2"
                                    >
                                        <AttachmentDownload
                                            v-for="attachment in message.attachments"
                                            :key="attachment.id"
                                            :attachment="attachment"
                                        />
                                    </div>

                                    <p class="mt-3 text-xs text-slate-500">
                                        {{ formatDate(message.created_at) }}
                                    </p>
                                </div>
                            </div>

                            <div
                                v-if="!messages.data.length"
                                class="py-8 text-center text-sm text-slate-500"
                            >
                                No messages available.
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-2 border-t px-5 py-3">
                            <template
                                v-for="(link, index) in messages.links"
                                :key="index"
                            >
                                <Link
                                    v-if="link.url"
                                    :href="link.url"
                                    preserve-scroll
                                    class="rounded border px-3 py-1.5 text-xs"
                                    :class="
                                        link.active
                                            ? 'bg-slate-900 text-white'
                                            : 'hover:bg-slate-100'
                                    "
                                >
                                    {{ paginationLabel(link.label) }}
                                </Link>
                            </template>
                        </div>

                        <div class="border-t p-5">
                            <div class="mb-4 flex flex-wrap gap-2">
                                <button
                                    v-if="permissions.reply"
                                    type="button"
                                    class="rounded-lg border px-4 py-2 text-sm font-medium"
                                    :class="
                                        replyMode === 'public'
                                            ? 'border-blue-600 bg-blue-600 text-white'
                                            : 'bg-white'
                                    "
                                    :disabled="submitting"
                                    @click="replyMode = 'public'"
                                >
                                    Public Reply
                                </button>

                                <button
                                    v-if="permissions.internal_note"
                                    type="button"
                                    class="flex items-center gap-2 rounded-lg border px-4 py-2 text-sm font-medium"
                                    :class="
                                        replyMode === 'internal'
                                            ? 'border-amber-400 bg-amber-100 text-amber-900'
                                            : 'bg-white'
                                    "
                                    :disabled="submitting"
                                    @click="replyMode = 'internal'"
                                >
                                    <Lock class="size-4" />
                                    Internal Note
                                </button>
                            </div>

                            <form
                                v-if="canSubmit"
                                class="space-y-3"
                                @submit.prevent="submitReply"
                            >
                                <div
                                    class="rounded-lg p-3 text-xs"
                                    :class="
                                        replyMode === 'internal'
                                            ? 'bg-amber-50 text-amber-900'
                                            : 'bg-blue-50 text-blue-800'
                                    "
                                >
                                    {{
                                        replyMode === 'internal'
                                            ? 'Private: visible only to administrators.'
                                            : 'Public: this reply will be visible to the customer.'
                                    }}
                                </div>

                                <textarea
                                    v-model="replyForm.message"
                                    :disabled="submitting"
                                    rows="6"
                                    maxlength="10000"
                                    required
                                    aria-label="Support message"
                                    :placeholder="
                                        replyMode === 'internal'
                                            ? 'Enter a private internal note...'
                                            : 'Write a reply to the customer...'
                                    "
                                    class="w-full rounded-lg border border-slate-300 bg-white p-3 text-sm"
                                />

                                <p
                                    v-if="replyForm.errors.message"
                                    class="text-xs text-red-700"
                                >
                                    {{ replyForm.errors.message }}
                                </p>

                                <AttachmentPicker
                                    :key="replyMode"
                                    v-model="replyForm.attachments"
                                    :disabled="submitting"
                                    :errors="attachmentErrors"
                                    :progress="
                                        replyForm.progress?.percentage ?? null
                                    "
                                />

                                <div
                                    class="flex items-center justify-between gap-3"
                                >
                                    <span class="text-xs text-slate-500">
                                        {{ replyForm.message.length }}/10000
                                    </span>

                                    <button
                                        type="submit"
                                        :disabled="
                                            submitting ||
                                            !replyForm.message.trim()
                                        "
                                        class="flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                                        :class="
                                            replyMode === 'internal'
                                                ? 'bg-amber-700'
                                                : 'bg-blue-700'
                                        "
                                    >
                                        <Send class="size-4" />

                                        {{
                                            replyForm.processing
                                                ? 'Saving...'
                                                : replyMode === 'internal'
                                                  ? 'Add Internal Note'
                                                  : 'Send Reply'
                                        }}
                                    </button>
                                </div>
                            </form>

                            <p v-else class="text-sm text-slate-500">
                                Replies are unavailable for this ticket.
                            </p>
                        </div>
                    </section>

                    <section class="rounded-xl border bg-white shadow-sm">
                        <div class="flex items-center gap-2 border-b p-5">
                            <Clock class="size-5 text-slate-500" />
                            <h3 class="font-semibold">Activity History</h3>
                        </div>

                        <div class="divide-y">
                            <div
                                v-for="event in events.data"
                                :key="event.id"
                                class="px-5 py-4"
                            >
                                <div
                                    class="flex flex-wrap justify-between gap-2"
                                >
                                    <p class="text-sm font-semibold">
                                        {{ label(event.event) }}
                                    </p>

                                    <p class="text-xs text-slate-500">
                                        {{ formatDate(event.created_at) }}
                                    </p>
                                </div>

                                <p class="mt-1 text-xs text-slate-600">
                                    By {{ event.actor ?? 'System' }}
                                </p>

                                <p
                                    v-if="
                                        event.metadata?.from !== undefined &&
                                        event.metadata?.to !== undefined
                                    "
                                    class="mt-2 text-xs text-slate-500"
                                >
                                    {{ label(String(event.metadata.from)) }}
                                    &rarr;
                                    {{ label(String(event.metadata.to)) }}
                                </p>
                            </div>

                            <p
                                v-if="!events.data.length"
                                class="p-5 text-sm text-slate-500"
                            >
                                No activity recorded.
                            </p>
                        </div>

                        <div class="flex flex-wrap gap-2 border-t p-4">
                            <template
                                v-for="(link, index) in events.links"
                                :key="index"
                            >
                                <Link
                                    v-if="link.url"
                                    :href="link.url"
                                    preserve-scroll
                                    class="rounded border px-3 py-1.5 text-xs"
                                    :class="
                                        link.active
                                            ? 'bg-slate-900 text-white'
                                            : 'hover:bg-slate-100'
                                    "
                                >
                                    {{ paginationLabel(link.label) }}
                                </Link>
                            </template>
                        </div>
                    </section>
                </div>

                <aside class="space-y-5">
                    <section class="rounded-xl border bg-white p-5 shadow-sm">
                        <h3 class="mb-4 font-semibold">Customer Information</h3>

                        <dl class="space-y-3 text-sm">
                            <div>
                                <dt class="text-xs text-slate-500">Name</dt>
                                <dd class="font-medium">
                                    {{ ticket.user?.name ?? 'Unknown' }}
                                </dd>
                            </div>

                            <div>
                                <dt class="text-xs text-slate-500">Email</dt>
                                <dd class="break-all">
                                    {{ ticket.user?.email ?? '-' }}
                                </dd>
                            </div>

                            <div>
                                <dt class="text-xs text-slate-500">
                                    Account Type
                                </dt>
                                <dd>
                                    {{
                                        label(
                                            ticket.user?.account_type ??
                                                'unknown',
                                        )
                                    }}
                                </dd>
                            </div>

                            <div>
                                <dt class="text-xs text-slate-500">
                                    Account Status
                                </dt>
                                <dd>
                                    {{
                                        label(
                                            ticket.user?.account_status ??
                                                'unknown',
                                        )
                                    }}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section
                        class="space-y-5 rounded-xl border bg-white p-5 shadow-sm"
                    >
                        <h3 class="font-semibold">Ticket Management</h3>

                        <form class="space-y-2" @submit.prevent="updateStatus">
                            <label class="block text-sm font-medium">
                                Ticket Status

                                <select
                                    v-model="statusForm.status"
                                    class="mt-2 w-full rounded-lg border border-slate-300 p-2 text-sm"
                                >
                                    <option
                                        v-for="status in availableStatuses"
                                        :key="status"
                                        :value="status"
                                    >
                                        {{ label(status) }}
                                    </option>
                                </select>
                            </label>

                            <p
                                v-if="statusForm.errors.status"
                                class="text-xs text-red-700"
                            >
                                {{ statusForm.errors.status }}
                            </p>

                            <button
                                type="submit"
                                :disabled="
                                    statusForm.processing ||
                                    statusForm.status === ticket.status
                                "
                                class="w-full rounded-lg bg-slate-900 p-2 text-sm text-white disabled:opacity-50"
                            >
                                Update Status
                            </button>
                        </form>

                        <form
                            class="space-y-2 border-t pt-4"
                            @submit.prevent="updatePriority"
                        >
                            <label class="block text-sm font-medium">
                                Priority

                                <select
                                    v-model="priorityForm.priority"
                                    class="mt-2 w-full rounded-lg border border-slate-300 p-2 text-sm"
                                >
                                    <option
                                        v-for="priority in priorities"
                                        :key="priority"
                                        :value="priority"
                                    >
                                        {{ label(priority) }}
                                    </option>
                                </select>
                            </label>

                            <p
                                v-if="priorityForm.errors.priority"
                                class="text-xs text-red-700"
                            >
                                {{ priorityForm.errors.priority }}
                            </p>

                            <button
                                type="submit"
                                :disabled="
                                    priorityForm.processing ||
                                    priorityForm.priority === ticket.priority
                                "
                                class="w-full rounded-lg bg-slate-900 p-2 text-sm text-white disabled:opacity-50"
                            >
                                Update Priority
                            </button>
                        </form>

                        <form
                            class="space-y-2 border-t pt-4"
                            @submit.prevent="updateAssignment"
                        >
                            <label class="block text-sm font-medium">
                                Assigned Administrator

                                <select
                                    v-model="assignmentForm.assigned_to"
                                    class="mt-2 w-full rounded-lg border border-slate-300 p-2 text-sm"
                                >
                                    <option :value="null">Unassigned</option>

                                    <option
                                        v-for="admin in administrators"
                                        :key="admin.id"
                                        :value="admin.id"
                                    >
                                        {{ admin.name }}
                                    </option>
                                </select>
                            </label>

                            <p
                                v-if="assignmentForm.errors.assigned_to"
                                class="text-xs text-red-700"
                            >
                                {{ assignmentForm.errors.assigned_to }}
                            </p>

                            <button
                                type="submit"
                                :disabled="
                                    assignmentForm.processing ||
                                    assignmentForm.assigned_to ===
                                        ticket.assigned_to
                                "
                                class="w-full rounded-lg bg-slate-900 p-2 text-sm text-white disabled:opacity-50"
                            >
                                Update Assignment
                            </button>
                        </form>
                    </section>

                    <section
                        class="space-y-3 rounded-xl border bg-white p-5 shadow-sm"
                    >
                        <h3 class="font-semibold">Ticket Timeline</h3>

                        <div>
                            <p class="text-xs text-slate-500">Created</p>
                            <p class="text-sm">
                                {{ formatDate(ticket.created_at) }}
                            </p>
                        </div>

                        <div>
                            <p class="text-xs text-slate-500">Resolved</p>
                            <p class="text-sm">
                                {{ formatDate(ticket.resolved_at) }}
                            </p>
                        </div>

                        <div>
                            <p class="text-xs text-slate-500">Closed</p>
                            <p class="text-sm">
                                {{ formatDate(ticket.closed_at) }}
                            </p>
                        </div>
                    </section>
                </aside>
            </div>
        </div>
    </AdminLayout>
</template>
