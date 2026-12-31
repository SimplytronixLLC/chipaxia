<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { formatMoney, formatNumber } from '@/lib/labels';

interface RfqUser {
    id: number;
    name?: string | null;
    email?: string | null;
}

interface RfqPart {
    id: number;
    part_number?: string | null;
    manufacturer?: string | null;
    lifecycle_status?: string | null;
}

interface MarketLogSummary {
    id: number;
    status?: string | null;
    created_at?: string | null;
}

interface RfqRow {
    part_id?: number | null;
    part?: RfqPart | null;
    id: number;
    mpn: string;
    manufacturer: string | null;
    quantity: number;
    target_price: string | number | null;
    status: string;
    company?: string | null;
    company_name?: string | null;
    phone?: string | null;
    contact_phone?: string | null;
    contact_name?: string | null;
    requester_name?: string | null;
    contact_email?: string | null;
    requester_email?: string | null;
    user?: RfqUser | null;
}

const props = defineProps<{
    rfqs: {
        data: RfqRow[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
        total: number;
    };
    filters: { search: string; status: string };
    recentLogsByPart?: Record<number, MarketLogSummary[]>;
    alternatesByPart?: Record<number, unknown[]>;
}>();

const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? 'all');
let timer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    router.get(
        '/admin/rfqs',
        {
            search: search.value || undefined,
            status: status.value !== 'all' ? status.value : undefined,
        },
        { preserveState: true, replace: true },
    );
};

watch(search, () => {
    if (timer) clearTimeout(timer);
    timer = setTimeout(applyFilters, 250);
});

watch(status, applyFilters);

const originName = (rfq: RfqRow) =>
    rfq.user?.name ||
    rfq.contact_name ||
    rfq.requester_name ||
    'Guest / Unknown';

const originEmail = (rfq: RfqRow) =>
    rfq.user?.email || rfq.contact_email || rfq.requester_email || null;

const originCompany = (rfq: RfqRow) => rfq.company || rfq.company_name || null;

const originPhone = (rfq: RfqRow) => rfq.phone || rfq.contact_phone || null;

const updateStatus = (rfq: RfqRow, nextStatus: string) => {
    router.patch(
        `/admin/rfqs/${rfq.id}`,
        { status: nextStatus },
        { preserveScroll: true },
    );
};

const needsExternalSourcing = (rfq: RfqRow): boolean => {
    const normalizedStatus = (rfq.status ?? '').toLowerCase();
    if (
        ['quoted', 'closed', 'fulfilled', 'cancelled'].includes(
            normalizedStatus,
        )
    ) {
        return false;
    }

    const partId = rfq.part_id ?? rfq.part?.id;
    const logs = partId ? (props.recentLogsByPart?.[partId] ?? []) : [];
    const alternates = partId ? (props.alternatesByPart?.[partId] ?? []) : [];
    const lifecycle = (rfq.part?.lifecycle_status ?? '').toLowerCase();
    const isLifecycleRisk = ['eol', 'nrnd', 'obs', 'obsolete'].includes(
        lifecycle,
    );

    return logs.length === 0 || (isLifecycleRisk && alternates.length === 0);
};
</script>

<template>
    <Head title="RFQ Queue — Chipaxia Admin" />
    <AdminLayout>
        <template #title>RFQ Queue ({{ formatNumber(rfqs.total) }})</template>

        <div class="mb-4 flex flex-wrap gap-3">
            <input
                v-model="search"
                type="text"
                placeholder="Search MPN, manufacturer, user, email, company, phone..."
                class="w-full max-w-md rounded-md border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-950"
            />
            <select
                v-model="status"
                class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
            >
                <option value="all">All statuses</option>
                <option value="open">Open</option>
                <option value="sourcing">Sourcing</option>
                <option value="quoted">Quoted</option>
                <option value="fulfilled">Fulfilled</option>
                <option value="cancelled">Cancelled</option>
            </select>
        </div>

        <div
            class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
        >
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead
                        class="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold text-slate-600 uppercase"
                    >
                        <tr>
                            <th class="px-5 py-3">MPN</th>
                            <th class="px-5 py-3">Manufacturer</th>
                            <th class="px-5 py-3">Origin</th>
                            <th class="px-5 py-3 text-right">Qty</th>
                            <th class="px-5 py-3 text-right">Target Price</th>
                            <th class="px-5 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <tr
                            v-for="rfq in rfqs.data"
                            :key="rfq.id"
                            class="hover:bg-slate-50"
                        >
                            <td
                                class="px-5 py-3 font-mono font-semibold text-slate-950"
                            >
                                {{ rfq.mpn || rfq.part?.part_number || '—' }}
                            </td>
                            <td class="px-5 py-3 text-slate-700">
                                {{ rfq.manufacturer ?? '—' }}
                            </td>
                            <td class="px-5 py-3 text-xs">
                                <p class="font-semibold text-slate-950">
                                    {{ originName(rfq) }}
                                </p>
                                <p
                                    v-if="originEmail(rfq)"
                                    class="text-slate-600"
                                >
                                    {{ originEmail(rfq) }}
                                </p>
                                <p class="text-slate-500">
                                    <span v-if="originCompany(rfq)">{{
                                        originCompany(rfq)
                                    }}</span>
                                    <span
                                        v-if="
                                            originCompany(rfq) &&
                                            originPhone(rfq)
                                        "
                                    >
                                        ·
                                    </span>
                                    <span
                                        v-if="originPhone(rfq)"
                                        class="font-mono"
                                        >{{ originPhone(rfq) }}</span
                                    >
                                    <span
                                        v-if="
                                            !originCompany(rfq) &&
                                            !originPhone(rfq)
                                        "
                                        >—</span
                                    >
                                </p>
                            </td>
                            <td class="px-5 py-3 text-right tabular-nums">
                                {{ formatNumber(rfq.quantity) }}
                            </td>
                            <td class="px-5 py-3 text-right tabular-nums">
                                {{
                                    rfq.target_price
                                        ? formatMoney(rfq.target_price)
                                        : '—'
                                }}
                            </td>
                            <td class="px-5 py-3">
                                <select
                                    :value="rfq.status"
                                    @change="
                                        updateStatus(
                                            rfq,
                                            ($event.target as HTMLSelectElement)
                                                .value,
                                        )
                                    "
                                    class="rounded-md border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-900"
                                >
                                    <option value="open">open</option>
                                    <option value="sourcing">sourcing</option>
                                    <option value="quoted">quoted</option>
                                    <option value="fulfilled">fulfilled</option>
                                    <option value="cancelled">cancelled</option>
                                </select>
                                <span
                                    v-if="needsExternalSourcing(rfq)"
                                    class="mt-1 inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-900"
                                >
                                    External sourcing needed
                                </span>
                            </td>
                        </tr>
                        <tr v-if="!rfqs.data.length">
                            <td
                                colspan="6"
                                class="px-5 py-10 text-center text-xs text-slate-500"
                            >
                                No RFQs found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="rfqs.links.length > 3"
                class="flex flex-wrap justify-end gap-1 border-t border-slate-200 bg-slate-50 px-5 py-3"
            >
                <Link
                    v-for="link in rfqs.links"
                    :key="link.label"
                    :href="link.url ?? ''"
                    v-html="link.label"
                    class="rounded px-2.5 py-1 text-xs font-medium"
                    :class="[
                        link.active
                            ? 'bg-[#0b1220] text-amber-400'
                            : 'text-slate-700 hover:bg-slate-200',
                        !link.url ? 'pointer-events-none opacity-40' : '',
                    ]"
                />
            </div>
        </div>
    </AdminLayout>
</template>
