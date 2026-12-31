<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { formatMoney, formatNumber } from '@/lib/labels';

defineProps<{
    discovery: {
        candidate_pairs: number;
        matched_originals: number;
        processed_originals: number;
        progress: { rules_version: string; outcome: string; total: number }[];
        inventory: { provider: string; total: number; fresh: number }[];
        mouser_calls: number;
        mouser_limit: number;
        digikey_calls: number;
        digikey_limit: number;
        as_of: string;
    };
    stats: {
        tracked_parts: number;
        verified_lots: number;
        verified_replacements: number;
        open_rfqs: number;
    };
    recent_rfqs: Array<{
        id: number;
        mpn: string;
        manufacturer: string | null;
        quantity: number;
        target_price: string | null;
        status: string;
        created_at: string;
    }>;
    recent_lots: Array<{
        id: number;
        lot_code: string;
        supplier_code: string;
        quantity: number;
        unit_price: string;
        date_code: string | null;
        part: {
            part_number: string;
            manufacturer: string;
        } | null;
    }>;
}>();
</script>

<template>
    <Head title="Admin Dashboard — Chipaxia" />

    <AdminLayout>
        <template #title>Operations Overview</template>
        <template #actions>
            <Link
                href="/admin/surplus"
                class="rounded-md bg-amber-500 px-4 py-2 text-xs font-semibold text-slate-950 transition hover:bg-amber-400"
            >
                + Add Surplus Lot
            </Link>
        </template>

        <!-- KPI Row -->
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
            >
                <p
                    class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase"
                >
                    Tracked Parts
                </p>
                <p
                    class="mt-2 text-3xl font-semibold text-slate-950 tabular-nums"
                >
                    {{ formatNumber(stats.tracked_parts) }}
                </p>
            </div>
            <div
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
            >
                <p
                    class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase"
                >
                    Verified Lots
                </p>
                <p
                    class="mt-2 text-3xl font-semibold text-slate-950 tabular-nums"
                >
                    {{ formatNumber(stats.verified_lots) }}
                </p>
            </div>
            <div
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
            >
                <p
                    class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase"
                >
                    Drop-In Cross-Refs
                </p>
                <p
                    class="mt-2 text-3xl font-semibold text-slate-950 tabular-nums"
                >
                    {{ formatNumber(stats.verified_replacements) }}
                </p>
            </div>
            <div
                class="rounded-xl border border-amber-300 bg-amber-50 p-5 shadow-sm"
            >
                <p
                    class="text-[11px] font-semibold tracking-[0.14em] text-amber-800 uppercase"
                >
                    Open RFQs
                </p>
                <p
                    class="mt-2 text-3xl font-semibold text-slate-950 tabular-nums"
                >
                    {{ formatNumber(stats.open_rfqs) }}
                </p>
            </div>
        </div>

        <section
            class="mt-6 rounded-xl border border-slate-200 bg-white p-5 text-slate-950 shadow-sm"
        >
            <h2 class="text-lg font-semibold">IC Alternate Discovery</h2>
            <p class="text-xs text-slate-500">
                Recorded progress across rule versions; candidates require
                engineering review. Snapshot: {{ discovery.as_of }}
            </p>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <div
                    v-for="metric in [
                        {
                            label: 'Parts with progress records',
                            value: discovery.processed_originals,
                        },
                        {
                            label: 'Originals with current-rule candidate rows',
                            value: discovery.matched_originals,
                        },
                        {
                            label: 'Current-rule candidate pairs',
                            value: discovery.candidate_pairs,
                        },
                    ]"
                    :key="metric.label"
                    class="rounded-lg border border-slate-200 p-4"
                >
                    <p class="text-xs text-slate-600">{{ metric.label }}</p>
                    <p class="mt-1 text-2xl font-semibold">
                        {{ formatNumber(metric.value) }}
                    </p>
                </div>
            </div>
            <div class="mt-5 grid gap-4 md:grid-cols-2">
                <div>
                    <h3 class="font-semibold">Recorded API usage today</h3>
                    <p class="mt-2 text-sm">
                        Mouser: {{ discovery.mouser_calls }} /
                        {{ discovery.mouser_limit }}
                    </p>
                    <p class="mt-2 text-sm">
                        DigiKey: {{ discovery.digikey_calls }} /
                        {{ discovery.digikey_limit }}
                    </p>
                    <p class="text-xs text-slate-500">
                        Application counters, not provider billing totals.
                    </p>
                </div>
                <div>
                    <h3 class="font-semibold">Distributor snapshots</h3>
                    <p
                        v-for="item in discovery.inventory"
                        :key="item.provider"
                        class="mt-2 text-sm"
                    >
                        {{ item.provider }}: {{ item.total }} records ·
                        {{ item.fresh }} fresh ·
                        {{ Number(item.total) - Number(item.fresh) }} stale
                    </p>
                    <p
                        v-if="!discovery.inventory.length"
                        class="text-sm text-slate-500"
                    >
                        No observations stored.
                    </p>
                    <p class="text-xs text-slate-500">
                        Fresh means checked within 24 hours, not confirmed
                        stock.
                    </p>
                </div>
            </div>
            <h3 class="mt-5 font-semibold">
                Discovery progress by rules version
            </h3>
            <div class="mt-2 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200">
                            <th class="p-2">Rules</th>
                            <th class="p-2">Outcome</th>
                            <th class="p-2 text-right">Records</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in discovery.progress"
                            :key="item.rules_version + ':' + item.outcome"
                            class="border-b border-slate-100"
                        >
                            <td class="p-2">{{ item.rules_version }}</td>
                            <td class="p-2">{{ item.outcome }}</td>
                            <td class="p-2 text-right">
                                {{ formatNumber(item.total) }}
                            </td>
                        </tr>
                        <tr v-if="!discovery.progress.length">
                            <td colspan="3" class="p-2 text-slate-500">
                                No batch progress recorded.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Tables -->
        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <!-- Recent RFQs -->
            <div
                class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
            >
                <div
                    class="flex items-center justify-between border-b border-slate-200 px-5 py-4"
                >
                    <h2 class="text-sm font-semibold text-slate-950">
                        Recent Sourcing Requests
                    </h2>
                    <Link
                        href="/admin/rfqs"
                        class="text-xs font-semibold text-amber-600 hover:underline"
                    >
                        View all
                    </Link>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold tracking-[0.1em] text-slate-600 uppercase"
                        >
                            <tr>
                                <th class="px-5 py-3">MPN</th>
                                <th class="px-5 py-3 text-right">Qty</th>
                                <th class="px-5 py-3 text-right">Target</th>
                                <th class="px-5 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <tr
                                v-for="rfq in recent_rfqs"
                                :key="rfq.id"
                                class="hover:bg-slate-50"
                            >
                                <td class="px-5 py-3">
                                    <p
                                        class="font-mono font-semibold text-slate-950"
                                    >
                                        {{ rfq.mpn }}
                                    </p>
                                    <p class="text-xs text-slate-500">
                                        {{ rfq.manufacturer ?? '—' }}
                                    </p>
                                </td>
                                <td
                                    class="px-5 py-3 text-right text-slate-900 tabular-nums"
                                >
                                    {{ formatNumber(rfq.quantity) }}
                                </td>
                                <td
                                    class="px-5 py-3 text-right text-slate-900 tabular-nums"
                                >
                                    {{
                                        rfq.target_price
                                            ? formatMoney(rfq.target_price)
                                            : '—'
                                    }}
                                </td>
                                <td class="px-5 py-3">
                                    <span
                                        class="inline-flex rounded bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-800 uppercase"
                                    >
                                        {{ rfq.status }}
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="!recent_rfqs.length">
                                <td
                                    colspan="4"
                                    class="px-5 py-8 text-center text-xs text-slate-500"
                                >
                                    No sourcing requests yet.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Recent Surplus Lots -->
            <div
                class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
            >
                <div
                    class="flex items-center justify-between border-b border-slate-200 px-5 py-4"
                >
                    <h2 class="text-sm font-semibold text-slate-950">
                        Latest Anonymous Lots
                    </h2>
                    <Link
                        href="/admin/surplus"
                        class="text-xs font-semibold text-amber-600 hover:underline"
                    >
                        View all
                    </Link>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold tracking-[0.1em] text-slate-600 uppercase"
                        >
                            <tr>
                                <th class="px-5 py-3">Part / Lot</th>
                                <th class="px-5 py-3">Supplier</th>
                                <th class="px-5 py-3 text-right">Qty</th>
                                <th class="px-5 py-3 text-right">Unit Price</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <tr
                                v-for="lot in recent_lots"
                                :key="lot.id"
                                class="hover:bg-slate-50"
                            >
                                <td class="px-5 py-3">
                                    <p
                                        class="font-mono font-semibold text-slate-950"
                                    >
                                        {{
                                            lot.part?.part_number ??
                                            lot.lot_code
                                        }}
                                    </p>
                                    <p class="text-xs text-slate-500">
                                        {{ lot.lot_code }} · DC
                                        {{ lot.date_code ?? '—' }}
                                    </p>
                                </td>
                                <td
                                    class="px-5 py-3 font-mono text-xs text-slate-700"
                                >
                                    {{ lot.supplier_code }}
                                </td>
                                <td
                                    class="px-5 py-3 text-right text-slate-900 tabular-nums"
                                >
                                    {{ formatNumber(lot.quantity) }}
                                </td>
                                <td
                                    class="px-5 py-3 text-right font-semibold text-slate-950 tabular-nums"
                                >
                                    {{ formatMoney(lot.unit_price) }}
                                </td>
                            </tr>
                            <tr v-if="!recent_lots.length">
                                <td
                                    colspan="4"
                                    class="px-5 py-8 text-center text-xs text-slate-500"
                                >
                                    No surplus lots listed yet.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
