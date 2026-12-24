<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

export interface MarketTargetPart {
    id: number;
    part_number: string;
    manufacturer?: string | null;
    lifecycle_status?: string | null;
}

export interface AlternatePart {
    id: number;
    part_number: string;
    manufacturer?: string | null;
    compatibility?: string | null;
    confidence?: string | null;
}

export interface SourcingLogItem {
    id: number;
    vendor_name: string;
    channel: string;
    status: string;
    quoted_qty?: number | null;
    unit_price?: number | null;
    lead_time_days?: number | null;
    notes?: string | null;
    created_at?: string;
}

const props = defineProps<{
    open: boolean;
    part: MarketTargetPart | null;
    sourcingRequestId?: number | null;
    alternates?: AlternatePart[];
    recentLogs?: SourcingLogItem[];
}>();

const emit = defineEmits<{
    close: [];
    logged: [];
}>();

const rawMpn = computed(() => (props.part?.part_number ?? '').trim());

const baseMpn = computed(() =>
    rawMpn.value.replace(
        /(?:[-/](?:ND|TR|CT|DKR|REEL7?|T&R|NOPB|PBF| Tray)|#.*)$/i,
        '',
    ),
);

const searchLinks = computed(() => {
    const q = encodeURIComponent(baseMpn.value || rawMpn.value);
    if (!q) return [];
    return [
        { name: 'Octopart', url: `https://octopart.com/search?q=${q}` },
        {
            name: 'DigiKey',
            url: `https://www.digikey.com/en/products/result?keywords=${q}`,
        },
        { name: 'Mouser', url: `https://www.mouser.com/c/?q=${q}` },
        {
            name: 'Arrow',
            url: `https://www.arrow.com/en/products/search?q=${q}`,
        },
    ];
});

const form = useForm({
    part_id: null as number | null,
    sourcing_request_id: null as number | null,
    vendor_name: '',
    channel: 'distributor',
    status: 'found',
    quoted_qty: '' as number | '',
    unit_price: '' as number | '',
    lead_time_days: '' as number | '',
    notes: '',
    promote_to_surplus: false,
});

watch(
    () => [props.open, props.part?.id, props.sourcingRequestId],
    ([isOpen]) => {
        if (!isOpen || !props.part) return;
        form.part_id = props.part.id;
        form.sourcing_request_id = props.sourcingRequestId ?? null;
        form.clearErrors();
    },
    { immediate: true },
);

const copyMpn = async (value: string) => {
    try {
        await navigator.clipboard.writeText(value);
    } catch {
        // Clipboard permission fallback is unnecessary for manual copy.
    }
};

const submit = () => {
    form.post('/admin/sourcing-logs', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset(
                'vendor_name',
                'quoted_qty',
                'unit_price',
                'lead_time_days',
                'notes',
                'promote_to_surplus',
            );
            emit('logged');
        },
    });
};
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open && part"
            class="fixed inset-0 z-50 flex justify-end bg-slate-950/60"
            @click.self="emit('close')"
        >
            <aside
                class="flex h-full w-full max-w-xl flex-col border-l border-slate-200 bg-white shadow-2xl"
            >
                <header
                    class="flex items-start justify-between border-b border-slate-200 bg-slate-50 px-6 py-4"
                >
                    <div>
                        <p
                            class="text-[11px] font-semibold tracking-wider text-amber-600 uppercase"
                        >
                            Market Check
                        </p>
                        <h2
                            class="mt-0.5 font-mono text-base font-bold text-slate-950"
                        >
                            {{ part.part_number }}
                        </h2>
                        <p class="text-xs text-slate-600">
                            {{ part.manufacturer ?? 'Unknown MFR' }}
                            <span
                                v-if="baseMpn !== rawMpn"
                                class="ml-2 rounded bg-slate-200 px-1.5 py-0.5 font-mono text-[11px] text-slate-800"
                            >
                                Base: {{ baseMpn }}
                            </span>
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="emit('close')"
                        class="rounded-md px-2.5 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-200"
                    >
                        Close
                    </button>
                </header>

                <div class="flex-1 space-y-6 overflow-y-auto px-6 py-5">
                    <section>
                        <div class="flex items-center justify-between">
                            <h3
                                class="text-xs font-semibold text-slate-700 uppercase"
                            >
                                External Search Links
                            </h3>
                            <button
                                type="button"
                                @click="copyMpn(baseMpn)"
                                class="text-xs font-semibold text-amber-600 hover:underline"
                            >
                                Copy Base MPN
                            </button>
                        </div>
                        <div
                            class="mt-2.5 grid grid-cols-2 gap-2 sm:grid-cols-4"
                        >
                            <a
                                v-for="link in searchLinks"
                                :key="link.name"
                                :href="link.url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="rounded-md border border-slate-300 bg-white px-3 py-2 text-center text-xs font-semibold text-slate-900 hover:border-amber-500 hover:bg-amber-50"
                            >
                                {{ link.name }} ↗
                            </a>
                        </div>
                    </section>

                    <section v-if="alternates?.length">
                        <h3
                            class="text-xs font-semibold text-slate-700 uppercase"
                        >
                            Known Cross-Refs
                        </h3>
                        <ul
                            class="mt-2 divide-y divide-slate-200 rounded-lg border border-slate-200"
                        >
                            <li
                                v-for="alt in alternates"
                                :key="alt.id"
                                class="flex items-center justify-between px-3.5 py-2 text-xs"
                            >
                                <span
                                    class="font-mono font-semibold text-slate-950"
                                    >{{ alt.part_number }}</span
                                >
                                <span class="text-slate-500"
                                    >{{ alt.compatibility ?? 'alternate' }} ·
                                    {{ alt.confidence ?? 'unverified' }}</span
                                >
                            </li>
                        </ul>
                    </section>

                    <section
                        class="rounded-xl border border-slate-200 bg-slate-50/70 p-4"
                    >
                        <h3
                            class="text-xs font-semibold text-slate-900 uppercase"
                        >
                            Log Market Finding
                        </h3>
                        <form @submit.prevent="submit" class="mt-3 space-y-3">
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label
                                        class="block text-xs font-semibold text-slate-700"
                                        >Vendor / Source</label
                                    >
                                    <input
                                        v-model="form.vendor_name"
                                        type="text"
                                        required
                                        placeholder="e.g. DigiKey, Apex Broker"
                                        class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-950"
                                    />
                                </div>
                                <div>
                                    <label
                                        class="block text-xs font-semibold text-slate-700"
                                        >Channel</label
                                    >
                                    <select
                                        v-model="form.channel"
                                        class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-950"
                                    >
                                        <option value="distributor">
                                            Distributor
                                        </option>
                                        <option value="broker_call">
                                            Broker Call / Email
                                        </option>
                                        <option value="manual_web">
                                            Manual Web Search
                                        </option>
                                    </select>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                <div>
                                    <label
                                        class="block text-xs font-semibold text-slate-700"
                                        >Status</label
                                    >
                                    <select
                                        v-model="form.status"
                                        class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-950"
                                    >
                                        <option value="found">Found</option>
                                        <option value="rfq_sent">
                                            RFQ Sent
                                        </option>
                                        <option value="lead_time_only">
                                            Lead Time Only
                                        </option>
                                        <option value="no_stock">
                                            No Stock
                                        </option>
                                    </select>
                                </div>
                                <div>
                                    <label
                                        class="block text-xs font-semibold text-slate-700"
                                        >Qty</label
                                    >
                                    <input
                                        v-model="form.quoted_qty"
                                        type="number"
                                        min="0"
                                        class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-950"
                                    />
                                </div>
                                <div>
                                    <label
                                        class="block text-xs font-semibold text-slate-700"
                                        >Unit Price</label
                                    >
                                    <input
                                        v-model="form.unit_price"
                                        type="number"
                                        step="0.0001"
                                        min="0"
                                        class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-950"
                                    />
                                </div>
                                <div>
                                    <label
                                        class="block text-xs font-semibold text-slate-700"
                                        >Lead (days)</label
                                    >
                                    <input
                                        v-model="form.lead_time_days"
                                        type="number"
                                        min="0"
                                        class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-950"
                                    />
                                </div>
                            </div>

                            <div>
                                <label
                                    class="block text-xs font-semibold text-slate-700"
                                    >Notes (date code, MOQ, packaging)</label
                                >
                                <textarea
                                    v-model="form.notes"
                                    rows="2"
                                    class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-950"
                                />
                            </div>

                            <label
                                v-if="form.status === 'found'"
                                class="flex items-center gap-2 text-xs text-slate-700"
                            >
                                <input
                                    v-model="form.promote_to_surplus"
                                    type="checkbox"
                                    class="rounded border-slate-300 text-amber-500"
                                />
                                Also add as a surplus stock offer
                            </label>

                            <p
                                v-if="Object.keys(form.errors).length"
                                class="text-xs text-red-600"
                            >
                                {{ Object.values(form.errors)[0] }}
                            </p>

                            <div class="flex justify-end gap-2 pt-1">
                                <button
                                    type="button"
                                    @click="emit('close')"
                                    class="rounded-md border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-700"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    :disabled="form.processing"
                                    class="rounded-md bg-amber-500 px-4 py-1.5 text-xs font-semibold text-slate-950 hover:bg-amber-400 disabled:opacity-50"
                                >
                                    Save Log
                                </button>
                            </div>
                        </form>
                    </section>

                    <section v-if="recentLogs?.length">
                        <h3
                            class="text-xs font-semibold text-slate-700 uppercase"
                        >
                            Recent Checks
                        </h3>
                        <div class="mt-2 space-y-2">
                            <div
                                v-for="log in recentLogs"
                                :key="log.id"
                                class="rounded-lg border border-slate-200 px-3.5 py-2.5 text-xs"
                            >
                                <div
                                    class="flex items-center justify-between font-semibold text-slate-900"
                                >
                                    <span
                                        >{{ log.vendor_name }} ·
                                        <span
                                            class="text-amber-700 uppercase"
                                            >{{ log.status }}</span
                                        ></span
                                    >
                                    <span class="font-mono text-slate-600">
                                        {{
                                            log.quoted_qty
                                                ? `${log.quoted_qty} pcs`
                                                : '—'
                                        }}
                                        <template v-if="log.unit_price != null">
                                            @ ${{ log.unit_price }}</template
                                        >
                                    </span>
                                </div>
                                <p v-if="log.notes" class="mt-1 text-slate-600">
                                    {{ log.notes }}
                                </p>
                            </div>
                        </div>
                    </section>
                </div>
            </aside>
        </div>
    </Teleport>
</template>
