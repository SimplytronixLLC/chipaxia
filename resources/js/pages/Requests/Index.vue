<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowUpRight, ClipboardList, Plus, Quote } from '@lucide/vue';
import StatusPill from '@/components/StatusPill.vue';
import { formatDate, formatMoney, formatNumber } from '@/lib/labels';

type RequestItem = {
    id: number;
    reference: string;
    part_number: string;
    manufacturer: string | null;
    quantity: number;
    target_price: string | null;
    needed_by: string | null;
    urgency: string;
    lifecycle_need: string;
    status: string;
    created_at: string | null;
    quote_count: number;
    best_quote_price: string | null;
};

const props = defineProps<{
    requests: RequestItem[];
}>();
</script>

<template>
    <Head title="Sourcing Requests — Chipaxia" />

    <div class="flex flex-col gap-6 p-4 sm:p-6 lg:p-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-xs font-semibold tracking-[0.18em] text-brand uppercase"
                >
                    RFQ Workspace
                </p>
                <h1
                    class="mt-2 text-2xl font-semibold tracking-tight text-foreground sm:text-3xl"
                >
                    Sourcing Requests
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Every requirement submitted under your account or work
                    email, with anonymous supply responses.
                </p>
            </div>
            <Link
                href="/rfq"
                class="inline-flex items-center gap-2 rounded-md bg-brand px-4 py-2.5 text-sm font-semibold text-brand-foreground hover:brightness-95"
            >
                <Plus class="size-4" />
                New sourcing request
            </Link>
        </div>

        <div class="overflow-hidden rounded-xl border border-border bg-card">
            <div v-if="props.requests.length === 0" class="p-12 text-center">
                <ClipboardList
                    class="mx-auto size-10 text-muted-foreground/50"
                />
                <h2 class="mt-4 text-base font-semibold">
                    No sourcing requests yet
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Submit an MPN, quantity, and delivery window to activate our
                    verified supply network.
                </p>
                <Link
                    href="/rfq"
                    class="mt-5 inline-block rounded-md bg-brand px-4 py-2 text-sm font-semibold text-brand-foreground"
                >
                    Submit your first RFQ
                </Link>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[860px] text-left text-sm">
                    <thead
                        class="border-b border-border bg-muted/60 text-[11px] font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-5 py-3.5">Reference / Part</th>
                            <th class="px-4 py-3.5">Status</th>
                            <th class="px-4 py-3.5 text-right">Qty</th>
                            <th class="px-4 py-3.5 text-right">Target</th>
                            <th class="px-4 py-3.5">Needed By</th>
                            <th class="px-4 py-3.5 text-right">
                                Anonymous Quotes
                            </th>
                            <th class="px-5 py-3.5 text-right">Open</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="req in props.requests"
                            :key="req.id"
                            class="transition hover:bg-muted/40"
                        >
                            <td class="px-5 py-4">
                                <Link
                                    :href="`/requests/${req.id}`"
                                    class="font-mono text-sm font-semibold text-foreground hover:text-brand"
                                >
                                    {{ req.part_number }}
                                </Link>
                                <p class="mt-0.5 text-xs text-muted-foreground">
                                    {{ req.reference }} ·
                                    {{ req.manufacturer || 'Manufacturer TBD' }}
                                </p>
                            </td>
                            <td class="px-4 py-4">
                                <StatusPill
                                    kind="request_status"
                                    :value="req.status"
                                />
                            </td>
                            <td class="px-4 py-4 text-right tabular-nums">
                                {{ formatNumber(req.quantity) }}
                            </td>
                            <td class="px-4 py-4 text-right tabular-nums">
                                {{ formatMoney(req.target_price) }}
                            </td>
                            <td class="px-4 py-4 text-xs text-muted-foreground">
                                {{ formatDate(req.needed_by) }}
                            </td>
                            <td class="px-4 py-4 text-right">
                                <span
                                    class="inline-flex items-center gap-1 text-xs font-semibold"
                                >
                                    <Quote class="size-3.5 text-brand" />
                                    {{ req.quote_count }}
                                </span>
                                <p
                                    v-if="req.best_quote_price"
                                    class="text-[11px] text-brand tabular-nums"
                                >
                                    from {{ formatMoney(req.best_quote_price) }}
                                </p>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <Link
                                    :href="`/requests/${req.id}`"
                                    class="inline-flex items-center gap-1 text-xs font-semibold text-foreground hover:text-brand"
                                >
                                    Details <ArrowUpRight class="size-3.5" />
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
