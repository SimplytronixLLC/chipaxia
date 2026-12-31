<script setup lang="ts">
import { computed, reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import {
    Headset,
    Search,
    Inbox,
    Clock,
    CheckCircle2,
    AlertCircle,
} from '@lucide/vue';

interface Administrator {
    id: number;
    name: string;
}

interface Ticket {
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
    } | null;
    assignee: Administrator | null;
    created_at: string | null;
    last_reply_at: string | null;
    unread: boolean;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

const props = defineProps<{
    tickets: {
        data: Ticket[];
        total: number;
        from: number | null;
        to: number | null;
        links: PaginationLink[];
    };
    filters: {
        search?: string;
        status?: string;
        priority?: string;
        category?: string;
        assigned_to?: number | string;
    };
    summary: Record<string, number>;
    statuses: string[];
    priorities: string[];
    categories: string[];
    administrators: Administrator[];
}>();

const filters = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
    priority: props.filters.priority ?? '',
    category: props.filters.category ?? '',
    assigned_to: String(props.filters.assigned_to ?? ''),
});

const total = computed(() =>
    Object.values(props.summary).reduce((sum, count) => sum + Number(count), 0),
);

const open = computed(
    () => Number(props.summary.open ?? 0) + Number(props.summary.reopened ?? 0),
);

const active = computed(
    () =>
        Number(props.summary.in_progress ?? 0) +
        Number(props.summary.awaiting_user ?? 0),
);

const resolved = computed(
    () =>
        Number(props.summary.resolved ?? 0) + Number(props.summary.closed ?? 0),
);

function label(value: string) {
    return value
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (char) => char.toUpperCase());
}

function formatDate(value: string | null) {
    return value ? new Date(value).toLocaleString() : '-';
}

function applyFilters() {
    const query = Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== ''),
    );

    router.get('/admin/support', query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function resetFilters() {
    Object.assign(filters, {
        search: '',
        status: '',
        priority: '',
        category: '',
        assigned_to: '',
    });

    applyFilters();
}

function priorityClass(priority: string) {
    const classes: Record<string, string> = {
        urgent: 'bg-red-100 text-red-800',
        high: 'bg-orange-100 text-orange-800',
        normal: 'bg-blue-100 text-blue-800',
        low: 'bg-slate-100 text-slate-700',
    };

    return classes[priority] ?? classes.normal;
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

function paginationLabel(value: string) {
    return value.replace('&laquo;', '<').replace('&raquo;', '>');
}
</script>

<template>
    <Head title="Support Tickets" />

    <AdminLayout>
        <template #title> Support Management </template>

        <div class="space-y-6">
            <div class="flex items-start gap-3">
                <div class="rounded-xl bg-slate-900 p-3 text-white">
                    <Headset class="size-6" />
                </div>

                <div>
                    <h2 class="text-2xl font-bold text-slate-950">
                        Support Tickets
                    </h2>

                    <p class="mt-1 text-sm text-slate-500">
                        Manage buyer and vendor support requests.
                    </p>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="rounded-xl border bg-white p-5 shadow-sm">
                    <div class="flex justify-between text-sm text-slate-500">
                        Total Tickets
                        <Inbox class="size-5" />
                    </div>

                    <p class="mt-3 text-3xl font-bold">{{ total }}</p>
                </div>

                <div class="rounded-xl border bg-white p-5 shadow-sm">
                    <div class="flex justify-between text-sm text-slate-500">
                        Open / Reopened
                        <AlertCircle class="size-5 text-blue-600" />
                    </div>

                    <p class="mt-3 text-3xl font-bold text-blue-700">
                        {{ open }}
                    </p>
                </div>

                <div class="rounded-xl border bg-white p-5 shadow-sm">
                    <div class="flex justify-between text-sm text-slate-500">
                        In Progress / Awaiting
                        <Clock class="size-5 text-amber-600" />
                    </div>

                    <p class="mt-3 text-3xl font-bold text-amber-700">
                        {{ active }}
                    </p>
                </div>

                <div class="rounded-xl border bg-white p-5 shadow-sm">
                    <div class="flex justify-between text-sm text-slate-500">
                        Resolved / Closed
                        <CheckCircle2 class="size-5 text-emerald-600" />
                    </div>

                    <p class="mt-3 text-3xl font-bold text-emerald-700">
                        {{ resolved }}
                    </p>
                </div>
            </div>

            <form
                class="space-y-4 rounded-xl border bg-white p-5 shadow-sm"
                @submit.prevent="applyFilters"
            >
                <div class="relative">
                    <Search
                        class="absolute top-3 left-3 size-4 text-slate-400"
                    />

                    <input
                        v-model="filters.search"
                        type="search"
                        maxlength="200"
                        aria-label="Search support tickets"
                        placeholder="Search reference, subject, name or email..."
                        class="w-full rounded-lg border border-slate-300 bg-white py-2.5 pr-3 pl-10 text-sm"
                    />
                </div>

                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <select
                        v-model="filters.status"
                        aria-label="Filter by status"
                        class="rounded-lg border border-slate-300 p-2.5 text-sm"
                    >
                        <option value="">All statuses</option>

                        <option
                            v-for="status in statuses"
                            :key="status"
                            :value="status"
                        >
                            {{ label(status) }}
                        </option>
                    </select>

                    <select
                        v-model="filters.priority"
                        aria-label="Filter by priority"
                        class="rounded-lg border border-slate-300 p-2.5 text-sm"
                    >
                        <option value="">All priorities</option>

                        <option
                            v-for="priority in priorities"
                            :key="priority"
                            :value="priority"
                        >
                            {{ label(priority) }}
                        </option>
                    </select>

                    <select
                        v-model="filters.category"
                        aria-label="Filter by category"
                        class="rounded-lg border border-slate-300 p-2.5 text-sm"
                    >
                        <option value="">All categories</option>

                        <option
                            v-for="category in categories"
                            :key="category"
                            :value="category"
                        >
                            {{ label(category) }}
                        </option>
                    </select>

                    <select
                        v-model="filters.assigned_to"
                        aria-label="Filter by assignee"
                        class="rounded-lg border border-slate-300 p-2.5 text-sm"
                    >
                        <option value="">All administrators</option>
                        <option value="0">Unassigned</option>

                        <option
                            v-for="admin in administrators"
                            :key="admin.id"
                            :value="String(admin.id)"
                        >
                            {{ admin.name }}
                        </option>
                    </select>
                </div>

                <div class="flex flex-wrap gap-2">
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white"
                    >
                        Apply Filters
                    </button>

                    <button
                        type="button"
                        class="rounded-lg border px-4 py-2 text-sm"
                        @click="resetFilters"
                    >
                        Reset
                    </button>
                </div>
            </form>

            <div class="overflow-hidden rounded-xl border bg-white shadow-sm">
                <div class="border-b px-5 py-4">
                    <h3 class="font-semibold">Ticket Inbox</h3>

                    <p class="text-xs text-slate-500">
                        {{ tickets.total }} matching tickets
                    </p>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-xs text-slate-600">
                            <tr>
                                <th class="px-4 py-3">Ticket</th>
                                <th class="px-4 py-3">Customer</th>
                                <th class="px-4 py-3">Priority</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Assigned To</th>
                                <th class="px-4 py-3">Last Activity</th>
                                <th class="px-4 py-3">Action</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="ticket in tickets.data"
                                :key="ticket.id"
                                class="hover:bg-slate-50"
                            >
                                <td class="min-w-56 px-4 py-4">
                                    <div class="flex items-center gap-2">
                                        <span
                                            v-if="ticket.unread"
                                            class="size-2 shrink-0 rounded-full bg-blue-600"
                                            aria-label="Unread activity"
                                        />

                                        <Link
                                            :href="`/admin/support/${ticket.id}`"
                                            class="font-semibold text-blue-700 hover:underline"
                                        >
                                            {{ ticket.reference }}
                                        </Link>
                                    </div>

                                    <p class="mt-1 font-medium">
                                        {{ ticket.subject }}
                                    </p>

                                    <p class="mt-1 text-xs text-slate-500">
                                        {{ label(ticket.category) }}
                                    </p>
                                </td>

                                <td class="px-4 py-4">
                                    <p class="font-medium">
                                        {{ ticket.user?.name ?? 'Unknown' }}
                                    </p>

                                    <p class="text-xs text-slate-500">
                                        {{ ticket.user?.email }}
                                    </p>

                                    <p class="mt-1 text-xs text-slate-500">
                                        {{
                                            label(
                                                ticket.user?.account_type ??
                                                    'unknown',
                                            )
                                        }}
                                    </p>
                                </td>

                                <td class="px-4 py-4">
                                    <span
                                        class="rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap"
                                        :class="priorityClass(ticket.priority)"
                                    >
                                        {{ label(ticket.priority) }}
                                    </span>
                                </td>

                                <td class="px-4 py-4">
                                    <span
                                        class="rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap"
                                        :class="statusClass(ticket.status)"
                                    >
                                        {{ label(ticket.status) }}
                                    </span>
                                </td>

                                <td class="px-4 py-4">
                                    {{ ticket.assignee?.name ?? 'Unassigned' }}
                                </td>

                                <td
                                    class="px-4 py-4 text-xs whitespace-nowrap text-slate-500"
                                >
                                    {{ formatDate(ticket.last_reply_at) }}
                                </td>

                                <td class="px-4 py-4">
                                    <Link
                                        :href="`/admin/support/${ticket.id}`"
                                        class="rounded-lg border px-3 py-2 text-xs font-medium whitespace-nowrap hover:bg-slate-100"
                                    >
                                        Open Ticket
                                    </Link>
                                </td>
                            </tr>

                            <tr v-if="!tickets.data.length">
                                <td colspan="7" class="py-16 text-center">
                                    <Inbox
                                        class="mx-auto size-10 text-slate-300"
                                    />

                                    <p class="mt-3 font-medium">
                                        No support tickets found
                                    </p>

                                    <p class="mt-1 text-sm text-slate-500">
                                        Try changing the selected filters.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-t p-4"
                >
                    <p class="text-xs text-slate-500">
                        Showing {{ tickets.from ?? 0 }} -
                        {{ tickets.to ?? 0 }} of {{ tickets.total }}
                    </p>

                    <div class="flex flex-wrap gap-1">
                        <template
                            v-for="(link, index) in tickets.links"
                            :key="index"
                        >
                            <Link
                                v-if="link.url"
                                :href="link.url"
                                preserve-scroll
                                class="rounded border px-3 py-1.5 text-xs"
                                :class="
                                    link.active
                                        ? 'border-slate-900 bg-slate-900 text-white'
                                        : 'hover:bg-slate-100'
                                "
                            >
                                {{ paginationLabel(link.label) }}
                            </Link>

                            <span
                                v-else
                                class="rounded border px-3 py-1.5 text-xs text-slate-300"
                            >
                                {{ paginationLabel(link.label) }}
                            </span>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
