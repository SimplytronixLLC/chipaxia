<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    Boxes,
    FileCheck2,
    LockKeyhole,
    RotateCcw,
    Search,
    ShieldCheck,
} from '@lucide/vue';
import { reactive } from 'vue';
import StatusPill from '@/components/StatusPill.vue';
import { formatMoney, formatNumber } from '@/lib/labels';

type OfferItem = {
    id: number;
    lot_code: string;
    supplier_code: string;
    source_type: string;
    region: string | null;
    quantity: number;
    moq: number;
    unit_price: string;
    date_code: string | null;
    condition: string;
    lead_time_days: number;
    verification_level: string;
    certifications: string[];
    is_verified: boolean;
    part: {
        id: number;
        part_number: string;
        manufacturer: string;
        description: string;
        package_type: string | null;
        lifecycle_status: string;
    } | null;
};

const props = defineProps<{
    offers: OfferItem[];
    source_types: string[];
    regions: string[];
    filters: {
        q: string;
        source_type: string;
        verification: string;
        region: string;
    };
    stats: { lots: number; units: number; anonymous_suppliers: number };
}>();

const form = reactive({
    q: props.filters.q,
    source_type: props.filters.source_type,
    verification: props.filters.verification,
    region: props.filters.region,
});

const apply = () =>
    router.get('/surplus', form, { preserveState: true, preserveScroll: true });

const reset = () => {
    Object.assign(form, {
        q: '',
        source_type: '',
        verification: '',
        region: '',
    });
    apply();
};
</script>

<template>
    <Head title="Anonymous OEM Surplus — Chipaxia" />

    <div class="min-h-screen bg-[#f8f9fb] text-slate-950">
        <!-- Forced dark hero so light/dark layout wrappers cannot wash out text -->
        <section
            class="relative overflow-hidden border-b border-slate-800 bg-[#0b1220] text-white"
        >
            <div class="absolute inset-0 circuit-grid opacity-20" />
            <div class="relative mx-auto max-w-7xl px-4 py-14 sm:px-6">
                <p
                    class="inline-flex items-center gap-2 text-xs font-semibold tracking-[0.18em] text-amber-400 uppercase"
                >
                    <LockKeyhole class="size-4" />
                    Confidential Excess Recovery
                </p>
                <h1
                    class="mt-3 max-w-3xl text-3xl font-semibold tracking-tight text-white sm:text-4xl lg:text-5xl"
                >
                    Anonymous OEM excess, surfaced without the supply-chain
                    noise.
                </h1>
                <p
                    class="mt-4 max-w-3xl text-sm leading-relaxed text-slate-300 sm:text-base"
                >
                    Every lot is offered under an anonymized supplier code.
                    Buyers evaluate date codes, certifications, and pricing
                    first; supplier identity is disclosed only under mutual NDA
                    or at purchase order. Chipaxia never takes title to
                    inventory.
                </p>
                <div class="mt-8 flex flex-wrap gap-8 text-sm">
                    <div>
                        <p
                            class="text-2xl font-semibold text-amber-400 tabular-nums"
                        >
                            {{ props.stats.lots }}
                        </p>
                        <p class="text-xs text-slate-400">active lots</p>
                    </div>
                    <div>
                        <p
                            class="text-2xl font-semibold text-white tabular-nums"
                        >
                            {{ formatNumber(props.stats.units) }}
                        </p>
                        <p class="text-xs text-slate-400">available units</p>
                    </div>
                    <div>
                        <p
                            class="text-2xl font-semibold text-white tabular-nums"
                        >
                            {{ props.stats.anonymous_suppliers }}
                        </p>
                        <p class="text-xs text-slate-400">
                            anonymized supplier codes
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
            <form
                class="rounded-xl border border-slate-200 bg-white p-4 text-slate-900 shadow-sm sm:p-5"
                @submit.prevent="apply"
            >
                <div class="grid gap-3 md:grid-cols-12">
                    <div class="relative md:col-span-4">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400"
                        />
                        <input
                            v-model="form.q"
                            type="text"
                            placeholder="MPN, manufacturer, lot code, or supplier code…"
                            class="w-full rounded-md border border-slate-300 bg-white py-2.5 pr-3 pl-9 text-sm text-slate-950 placeholder:text-slate-400 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/30 focus:outline-none"
                        />
                    </div>
                    <select
                        v-model="form.source_type"
                        class="rounded-md border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-950 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/30 focus:outline-none md:col-span-3"
                    >
                        <option value="">All source types</option>
                        <option
                            v-for="type in props.source_types"
                            :key="type"
                            :value="type"
                        >
                            {{ type.replaceAll('_', ' ').toUpperCase() }}
                        </option>
                    </select>
                    <select
                        v-model="form.verification"
                        class="rounded-md border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-950 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/30 focus:outline-none md:col-span-2"
                    >
                        <option value="">All screening</option>
                        <option value="authenticated">Authenticated</option>
                        <option value="screened">Screened</option>
                    </select>
                    <select
                        v-model="form.region"
                        class="rounded-md border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-950 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/30 focus:outline-none md:col-span-3"
                    >
                        <option value="">All regions</option>
                        <option
                            v-for="region in props.regions"
                            :key="region"
                            :value="region"
                        >
                            {{ region }}
                        </option>
                    </select>
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-950"
                        @click="reset"
                    >
                        <RotateCcw class="size-3.5" /> Reset
                    </button>
                    <button
                        type="submit"
                        class="rounded-md bg-amber-500 px-4 py-2 text-xs font-semibold text-slate-950 transition hover:bg-amber-400"
                    >
                        Filter lots
                    </button>
                </div>
            </form>

            <div class="mt-6 flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm text-slate-600">
                    <strong class="font-semibold text-slate-950">{{
                        props.offers.length
                    }}</strong>
                    {{ props.offers.length === 1 ? 'lot' : 'lots' }} available
                </p>
                <span
                    class="inline-flex items-center gap-1.5 text-xs text-slate-600"
                >
                    <ShieldCheck class="size-4 text-amber-600" /> COC · Date
                    code · X-Ray · Decap
                </span>
            </div>

            <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="offer in props.offers"
                    :key="offer.id"
                    class="flex flex-col rounded-xl border border-slate-200 bg-white p-5 text-slate-900 transition hover:border-amber-400 hover:shadow-sm"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <Link
                                v-if="offer.part"
                                :href="`/catalog/${offer.part.id}`"
                                class="font-mono text-base font-semibold text-slate-950 transition hover:text-amber-600"
                            >
                                {{ offer.part.part_number }}
                            </Link>
                            <p
                                v-else
                                class="font-mono text-base font-semibold text-slate-950"
                            >
                                {{ offer.lot_code }}
                            </p>
                            <p class="mt-0.5 truncate text-xs text-slate-600">
                                {{
                                    offer.part?.manufacturer ??
                                    'Manufacturer TBD'
                                }}
                            </p>
                        </div>
                        <StatusPill
                            v-if="offer.part"
                            kind="lifecycle"
                            :value="offer.part.lifecycle_status"
                        />
                    </div>

                    <div class="mt-4 flex flex-wrap gap-1.5">
                        <StatusPill kind="source" :value="offer.source_type" />
                        <StatusPill
                            kind="verification"
                            :value="offer.verification_level"
                            :tone="offer.is_verified ? 'emerald' : 'amber'"
                        />
                    </div>

                    <div
                        class="mt-4 grid grid-cols-3 gap-2 rounded-lg border border-slate-200/80 bg-slate-50 p-3 text-center"
                    >
                        <div>
                            <p
                                class="text-[10px] font-medium tracking-wider text-slate-500 uppercase"
                            >
                                Qty
                            </p>
                            <p
                                class="mt-0.5 text-sm font-semibold text-slate-950 tabular-nums"
                            >
                                {{ formatNumber(offer.quantity) }}
                            </p>
                        </div>
                        <div>
                            <p
                                class="text-[10px] font-medium tracking-wider text-slate-500 uppercase"
                            >
                                Date Code
                            </p>
                            <p
                                class="mt-0.5 font-mono text-sm font-semibold text-slate-950"
                            >
                                {{ offer.date_code ?? '—' }}
                            </p>
                        </div>
                        <div>
                            <p
                                class="text-[10px] font-medium tracking-wider text-slate-500 uppercase"
                            >
                                Unit Price
                            </p>
                            <p
                                class="mt-0.5 text-sm font-semibold text-amber-700 tabular-nums"
                            >
                                {{ formatMoney(offer.unit_price) }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="offer.certifications.length"
                        class="mt-4 flex flex-wrap gap-1.5"
                    >
                        <span
                            v-for="cert in offer.certifications"
                            :key="cert"
                            class="inline-flex items-center gap-1 rounded border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10px] font-medium text-slate-700"
                        >
                            <FileCheck2 class="size-3 text-emerald-700" />
                            {{ cert }}
                        </span>
                    </div>

                    <div class="mt-auto border-t border-slate-200 pt-4">
                        <div
                            class="flex items-center justify-between gap-2 text-[11px] text-slate-500"
                        >
                            <span class="font-mono"
                                >{{ offer.lot_code }} ·
                                {{ offer.supplier_code }}</span
                            >
                            <span>{{ offer.region ?? 'Global' }}</span>
                        </div>
                        <div
                            class="mt-3 flex items-center justify-between gap-2"
                        >
                            <Link
                                :href="`/surplus/${offer.id}`"
                                class="inline-flex items-center gap-1 text-xs font-semibold text-slate-900 transition hover:text-amber-600"
                            >
                                Lot details <ArrowUpRight class="size-3.5" />
                            </Link>
                            <Link
                                v-if="offer.part"
                                :href="`/rfq?part=${encodeURIComponent(offer.part.part_number)}&qty=${offer.moq}&lot=${encodeURIComponent(offer.lot_code)}`"
                                class="rounded-md bg-slate-950 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-slate-800"
                            >
                                Inquire
                            </Link>
                        </div>
                    </div>
                </article>
            </div>

            <div
                v-if="props.offers.length === 0"
                class="mt-6 rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center text-slate-900"
            >
                <Boxes class="mx-auto size-10 text-slate-400" />
                <h3 class="mt-4 text-base font-semibold text-slate-950">
                    No lots match those filters
                </h3>
                <p class="mt-1 text-sm text-slate-600">
                    Submit a sourcing request to activate a confidential search
                    across our network.
                </p>
                <Link
                    href="/rfq"
                    class="mt-5 inline-block rounded-md bg-amber-500 px-4 py-2 text-sm font-semibold text-slate-950 transition hover:bg-amber-400"
                >
                    Submit RFQ
                </Link>
            </div>
        </div>
    </div>
</template>
