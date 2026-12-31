<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import {
    Headset,
    Plus,
    Search,
    Ticket,
    Clock,
    CheckCircle2,
    MessageSquare,
} from '@lucide/vue';

interface TicketItem {
    id: number;
    reference: string;
    subject: string;
    category: string;
    priority: string;
    status: string;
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
        data: TicketItem[];
        links: PaginationLink[];
        total: number;
    };
    filters: {
        search?: string;
        status?: string;
        category?: string;
    };
    summary: Record<string, number>;
    statuses: string[];
    categories: string[];
}>();

const breadcrumbs = [
    {
        title: 'Help & Support',
        href: '/support/tickets',
    },
    {
        title: 'My Tickets',
        href: '/support/tickets',
    },
];

const filters = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
    category: props.filters.category ?? '',
});

const cards = computed(() => [
    {
        label: 'Total tickets',
        value: Object.values(props.summary).reduce(
            (total, value) => total + Number(value),
            0,
        ),
        icon: Ticket,
    },
    {
        label: 'Open',
        value:
            Number(props.summary.open ?? 0) +
            Number(props.summary.reopened ?? 0),
        icon: MessageSquare,
    },
    {
        label: 'In progress',
        value:
            Number(props.summary.in_progress ?? 0) +
            Number(props.summary.awaiting_user ?? 0),
        icon: Clock,
    },
    {
        label: 'Resolved / Closed',
        value:
            Number(props.summary.resolved ?? 0) +
            Number(props.summary.closed ?? 0),
        icon: CheckCircle2,
    },
]);

function formatLabel(value: string): string {
    return value
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (char) => char.toUpperCase());
}

function formatDate(value: string | null): string {
    if (!value) return '-';

    return new Date(value).toLocaleString();
}

function applyFilters() {
    router.get(
        '/support/tickets',
        { ...filters },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function resetFilters() {
    filters.search = '';
    filters.status = '';
    filters.category = '';
    applyFilters();
}

function statusClass(status: string): string {
    switch (status) {
        case 'open':
        case 'reopened':
            return 'bg-blue-500/10 text-blue-600 dark:text-blue-400';
        case 'in_progress':
            return 'bg-amber-500/10 text-amber-600 dark:text-amber-400';
        case 'awaiting_user':
            return 'bg-purple-500/10 text-purple-600 dark:text-purple-400';
        case 'resolved':
            return 'bg-green-500/10 text-green-600 dark:text-green-400';
        default:
            return 'bg-muted text-muted-foreground';
    }
}
</script>

<template>
    <Head title="My Support Tickets" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="flex items-center gap-2 text-2xl font-semibold">
                        <Headset class="size-6" />
                        Help &amp; Support
                    </h1>

                    <p class="mt-1 text-sm text-muted-foreground">
                        Manage your support requests and communicate with the
                        Chipaxia support team.
                    </p>
                </div>

                <Link
                    href="/support/tickets/create"
                    class="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:opacity-90"
                >
                    <Plus class="size-4" />
                    New Support Ticket
                </Link>
            </div>

            <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
                <div
                    v-for="card in cards"
                    :key="card.label"
                    class="rounded-xl border bg-card p-4"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-muted-foreground">
                            {{ card.label }}
                        </span>

                        <component
                            :is="card.icon"
                            class="size-5 text-muted-foreground"
                        />
                    </div>

                    <div class="mt-3 text-3xl font-semibold">
                        {{ card.value }}
                    </div>
                </div>
            </div>

            <div class="rounded-xl border bg-card">
                <form
                    class="flex flex-wrap items-end gap-3 border-b p-4"
                    @submit.prevent="applyFilters"
                >
                    <div class="min-w-48 flex-1">
                        <label class="mb-1 block text-sm font-medium">
                            Search
                        </label>

                        <div class="relative">
                            <Search
                                class="absolute top-3 left-3 size-4 text-muted-foreground"
                            />

                            <input
                                v-model="filters.search"
                                type="search"
                                maxlength="200"
                                placeholder="Reference or subject"
                                class="w-full rounded-md border bg-background py-2 pr-3 pl-9 text-sm"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">
                            Status
                        </label>

                        <select
                            v-model="filters.status"
                            class="rounded-md border bg-background p-2 text-sm"
                        >
                            <option value="">All statuses</option>
                            <option
                                v-for="status in statuses"
                                :key="status"
                                :value="status"
                            >
                                {{ formatLabel(status) }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium">
                            Category
                        </label>

                        <select
                            v-model="filters.category"
                            class="rounded-md border bg-background p-2 text-sm"
                        >
                            <option value="">All categories</option>
                            <option
                                v-for="category in categories"
                                :key="category"
                                :value="category"
                            >
                                {{ formatLabel(category) }}
                            </option>
                        </select>
                    </div>

                    <button
                        type="submit"
                        class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground"
                    >
                        Search
                    </button>

                    <button
                        type="button"
                        class="rounded-md border px-4 py-2 text-sm"
                        @click="resetFilters"
                    >
                        Reset
                    </button>
                </form>

                <div
                    v-if="tickets.data.length === 0"
                    class="flex flex-col items-center gap-3 p-12 text-center"
                >
                    <Ticket class="size-12 text-muted-foreground" />

                    <h2 class="text-lg font-medium">
                        No support tickets found
                    </h2>

                    <p class="text-sm text-muted-foreground">
                        Create a ticket if you need assistance, or adjust your
                        search filters.
                    </p>

                    <Link
                        href="/support/tickets/create"
                        class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground"
                    >
                        Create Support Ticket
                    </Link>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b bg-muted/40">
                            <tr>
                                <th class="p-4 font-medium">Reference</th>
                                <th class="p-4 font-medium">Subject</th>
                                <th class="p-4 font-medium">Category</th>
                                <th class="p-4 font-medium">Priority</th>
                                <th class="p-4 font-medium">Status</th>
                                <th class="p-4 font-medium">Last activity</th>
                            </tr>
                        </thead>

                        <tbody>
                            <tr
                                v-for="ticket in tickets.data"
                                :key="ticket.id"
                                class="border-b last:border-0 hover:bg-muted/30"
                            >
                                <td class="p-4 whitespace-nowrap">
                                    <Link
                                        :href="`/support/tickets/${ticket.id}`"
                                        class="font-medium text-primary hover:underline"
                                    >
                                        {{ ticket.reference }}
                                    </Link>
                                </td>

                                <td class="min-w-48 p-4">
                                    <Link
                                        :href="`/support/tickets/${ticket.id}`"
                                        class="hover:underline"
                                    >
                                        {{ ticket.subject }}
                                    </Link>

                                    <span
                                        v-if="ticket.unread"
                                        class="ml-2 text-xs font-medium text-blue-600"
                                    >
                                        New reply
                                    </span>
                                </td>

                                <td class="p-4">
                                    {{ formatLabel(ticket.category) }}
                                </td>

                                <td class="p-4">
                                    <span
                                        :class="{
                                            'font-semibold text-red-600':
                                                ticket.priority === 'urgent',
                                            'font-medium text-amber-600':
                                                ticket.priority === 'high',
                                        }"
                                    >
                                        {{ formatLabel(ticket.priority) }}
                                    </span>
                                </td>

                                <td class="p-4 whitespace-nowrap">
                                    <span
                                        class="rounded-full px-2.5 py-1 text-xs font-medium"
                                        :class="statusClass(ticket.status)"
                                    >
                                        {{ formatLabel(ticket.status) }}
                                    </span>
                                </td>

                                <td
                                    class="p-4 whitespace-nowrap text-muted-foreground"
                                >
                                    {{ formatDate(ticket.last_reply_at) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="tickets.links.length > 3"
                    class="flex flex-wrap justify-center gap-2 border-t p-4"
                >
                    <template
                        v-for="(link, index) in tickets.links"
                        :key="index"
                    >
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            class="rounded-md border px-3 py-1.5 text-sm"
                            :class="
                                link.active
                                    ? 'bg-primary text-primary-foreground'
                                    : 'hover:bg-muted'
                            "
                        >
                            {{
                                link.label
                                    .replace('&laquo;', '')
                                    .replace('&raquo;', '')
                            }}
                        </Link>

                        <span
                            v-else
                            class="px-3 py-1.5 text-sm text-muted-foreground"
                        >
                            {{
                                link.label
                                    .replace('&laquo;', '')
                                    .replace('&raquo;', '')
                            }}
                        </span>
                    </template>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
