<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ArrowRight,
    ArrowUpRight,
    BadgeCheck,
    Boxes,
    Cpu,
    FileSearch,
    GitCompareArrows,
    LockKeyhole,
    Search,
    ShieldCheck,
    Sparkles,
    Zap,
} from '@lucide/vue';
import StatusPill from '@/components/StatusPill.vue';
import { formatMoney, formatNumber } from '@/lib/labels';

type PartItem = {
    id: number;
    part_number: string;
    manufacturer: string;
    category: string;
    description: string;
    package_type: string | null;
    lifecycle_status: string;
    eol_date: string | null;
    offer_count: number;
    total_stock: number;
    best_price: string | null;
    replacement_count: number;
    top_replacement: string | null;
};

type LotItem = {
    id: number;
    lot_code: string;
    supplier_code: string;
    source_type: string;
    quantity: number;
    unit_price: string;
    date_code: string | null;
    certifications: string[];
    part: {
        part_number: string;
        manufacturer: string;
        lifecycle_status: string;
    } | null;
};

const props = defineProps<{
    stats: {
        tracked_parts: number;
        verified_lots: number;
        available_units: number;
        verified_replacements: number;
        sourcing_requests: number;
        anonymous_suppliers: number;
    };
    featured_parts: PartItem[];
    recent_lots: LotItem[];
}>();

const lookup = useForm({ mpn: '' });
const submitLookup = () => {
    lookup.post('/parts/search', { preserveScroll: true });
};

const advantages = [
    {
        icon: Cpu,
        eyebrow: '01 / Pure-play focus',
        title: 'Obsolescence is the whole business',
        body: 'We do not push undifferentiated catalog feeds. Every engagement is centered on EOL notices, last-time buys, NRND transitions, and parts your authorized distributor can no longer source.',
    },
    {
        icon: GitCompareArrows,
        eyebrow: '02 / Engineering-led',
        title: 'Verified drop-in replacements',
        body: 'Our cross-reference library pairs legacy silicon with form-fit-function and pin-compatible alternates, with electrical deltas and engineering review status called out before you commit.',
    },
    {
        icon: LockKeyhole,
        eyebrow: '03 / Zero inventory',
        title: 'Anonymous factory surplus',
        body: 'We never hold stock. Buyers receive verified OEM excess and authorized factory surplus through anonymized supplier codes, with identity released only under NDA or at PO.',
    },
];

const steps = [
    {
        step: '01',
        title: 'Submit a requirement',
        body: 'Share the MPN, manufacturer, quantity, target price, and required delivery window. No catalog account or minimum spend needed.',
    },
    {
        step: '02',
        title: 'Engineering cross-reference',
        body: 'We check PCN/EOL history and verify whether a drop-in or pin-compatible alternate can keep the board unchanged.',
    },
    {
        step: '03',
        title: 'Anonymous supply matching',
        body: 'Our network returns screened lots from OEM excess, factory surplus, and authorized channels — supplier identities withheld until you approve.',
    },
    {
        step: '04',
        title: 'Verify & release',
        body: 'Date-code, COC, X-Ray, and decap checks are completed before shipment, with full chain-of-custody documentation.',
    },
];
</script>

<template>
    <Head title="Chipaxia — EOL &amp; Obsolete Semiconductor Sourcing">
        <meta
            name="description"
            content="Zero-inventory B2B sourcing for EOL, obsolete, and hard-to-find semiconductors. Verified drop-in replacements and anonymous OEM excess inventory recovery."
        />
    </Head>

    <div class="min-h-screen bg-[#f8f9fb] text-slate-950">
        <!-- Hero -->
        <section
            class="relative overflow-hidden border-b border-slate-800 bg-[#0b1220] text-white"
        >
            <div class="absolute inset-0 circuit-grid opacity-25" />
            <div
                class="pointer-events-none absolute -top-32 right-0 size-[36rem] rounded-full bg-amber-500/15 blur-3xl"
            />
            <div class="relative mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:py-24">
                <div class="grid items-center gap-12 lg:grid-cols-12">
                    <div class="lg:col-span-7">
                        <div
                            class="inline-flex items-center gap-2 rounded-full border border-amber-400/35 bg-amber-500/15 px-3 py-1 text-[11px] font-semibold tracking-[0.18em] text-amber-300 uppercase"
                        >
                            <span class="size-1.5 rounded-full bg-amber-400" />
                            Zero-inventory component brokerage
                        </div>

                        <h1
                            class="mt-6 text-4xl leading-[1.08] font-semibold tracking-tight text-white sm:text-5xl lg:text-6xl"
                        >
                            When a part goes
                            <span class="text-amber-400">EOL</span>,<br />
                            we find the way forward.
                        </h1>

                        <p
                            class="mt-6 max-w-2xl text-base leading-relaxed text-slate-300 sm:text-lg"
                        >
                            Chipaxia connects electronics buyers, EMS providers,
                            and OEMs with
                            <strong class="font-semibold text-white"
                                >verified drop-in replacements</strong
                            >
                            and
                            <strong class="font-semibold text-white"
                                >anonymous factory surplus</strong
                            >
                            for the obsolete, NRND, and hard-to-find
                            semiconductors that standard distribution can no
                            longer supply.
                        </p>

                        <div class="mt-8 flex flex-wrap gap-3">
                            <Link
                                href="/rfq"
                                class="inline-flex items-center gap-2 rounded-md bg-amber-500 px-6 py-3 text-sm font-semibold text-slate-950 shadow transition hover:bg-amber-400"
                            >
                                Submit a sourcing request
                                <ArrowUpRight class="size-4" />
                            </Link>
                            <Link
                                href="/catalog"
                                class="inline-flex items-center gap-2 rounded-md border border-slate-600 bg-slate-900/70 px-6 py-3 text-sm font-semibold text-white transition hover:bg-slate-800"
                            >
                                Browse verified supply
                                <ArrowRight class="size-4" />
                            </Link>
                        </div>

                        <form
                            class="mt-10 max-w-xl rounded-lg border border-slate-700 bg-slate-900/90 p-2 backdrop-blur"
                            @submit.prevent="submitLookup"
                        >
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <div class="relative flex-1">
                                    <Search
                                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400"
                                    />
                                    <input
                                        v-model="lookup.mpn"
                                        type="text"
                                        name="mpn"
                                        placeholder="Enter an MPN for instant part intelligence…"
                                        class="w-full rounded-md border-0 bg-transparent py-2.5 pr-3 pl-10 text-sm text-white placeholder:text-slate-400 focus:ring-2 focus:ring-amber-400 focus:outline-none"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    :disabled="lookup.processing"
                                    class="inline-flex items-center justify-center gap-1.5 rounded-md bg-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-950 transition hover:bg-white disabled:opacity-60"
                                >
                                    <Sparkles class="size-4" />
                                    {{
                                        lookup.processing
                                            ? 'Looking up…'
                                            : 'Lookup MPN'
                                    }}
                                </button>
                            </div>
                        </form>
                        <p class="mt-2.5 text-xs text-slate-400">
                            On-demand PCN / EOL intelligence and pin-to-pin
                            cross-references. Try
                            <button
                                type="button"
                                class="font-mono text-amber-400 underline-offset-2 hover:underline"
                                @click="lookup.mpn = 'LM2576T-5.0'"
                            >
                                LM2576T-5.0
                            </button>
                            or
                            <button
                                type="button"
                                class="font-mono text-amber-400 underline-offset-2 hover:underline"
                                @click="lookup.mpn = 'MC9S12XEP100MAG'"
                            >
                                MC9S12XEP100MAG
                            </button>
                        </p>
                    </div>

                    <!-- Live supply signal panel -->
                    <div class="lg:col-span-5">
                        <div
                            class="rounded-xl border border-slate-700/80 bg-slate-900/95 p-6 shadow-2xl"
                        >
                            <div
                                class="flex items-center justify-between border-b border-slate-800 pb-4"
                            >
                                <div>
                                    <p
                                        class="text-[10px] font-semibold tracking-[0.2em] text-amber-400 uppercase"
                                    >
                                        Live Supply Signal
                                    </p>
                                    <p
                                        class="mt-1 text-sm font-medium text-white"
                                    >
                                        Verified network snapshot
                                    </p>
                                </div>
                                <span
                                    class="inline-flex items-center gap-1.5 rounded border border-emerald-500/35 bg-emerald-500/15 px-2 py-1 text-[10px] font-semibold tracking-wider text-emerald-300 uppercase"
                                >
                                    <span
                                        class="size-1.5 rounded-full bg-emerald-400"
                                    />
                                    Active
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-3 py-5">
                                <div
                                    class="rounded-lg border border-slate-800 bg-slate-950/70 p-3.5"
                                >
                                    <p
                                        class="text-[10px] tracking-[0.14em] text-slate-400 uppercase"
                                    >
                                        Verified lots
                                    </p>
                                    <p
                                        class="mt-1 text-2xl font-semibold text-white tabular-nums"
                                    >
                                        {{ props.stats.verified_lots }}
                                    </p>
                                </div>
                                <div
                                    class="rounded-lg border border-slate-800 bg-slate-950/70 p-3.5"
                                >
                                    <p
                                        class="text-[10px] tracking-[0.14em] text-slate-400 uppercase"
                                    >
                                        Available units
                                    </p>
                                    <p
                                        class="mt-1 text-2xl font-semibold text-white tabular-nums"
                                    >
                                        {{
                                            formatNumber(
                                                props.stats.available_units,
                                            )
                                        }}
                                    </p>
                                </div>
                                <div
                                    class="rounded-lg border border-slate-800 bg-slate-950/70 p-3.5"
                                >
                                    <p
                                        class="text-[10px] tracking-[0.14em] text-slate-400 uppercase"
                                    >
                                        Verified drop-ins
                                    </p>
                                    <p
                                        class="mt-1 text-2xl font-semibold text-amber-400 tabular-nums"
                                    >
                                        {{ props.stats.verified_replacements }}
                                    </p>
                                </div>
                                <div
                                    class="rounded-lg border border-slate-800 bg-slate-950/70 p-3.5"
                                >
                                    <p
                                        class="text-[10px] tracking-[0.14em] text-slate-400 uppercase"
                                    >
                                        Anonymous sources
                                    </p>
                                    <p
                                        class="mt-1 text-2xl font-semibold text-white tabular-nums"
                                    >
                                        {{ props.stats.anonymous_suppliers }}
                                    </p>
                                </div>
                            </div>

                            <div class="border-t border-slate-800 pt-4">
                                <p
                                    class="text-[10px] font-semibold tracking-[0.16em] text-slate-400 uppercase"
                                >
                                    Recent verified lots
                                </p>
                                <div class="mt-3 space-y-2.5">
                                    <Link
                                        v-for="lot in props.recent_lots"
                                        :key="lot.id"
                                        :href="`/surplus/${lot.id}`"
                                        class="flex items-center justify-between gap-3 rounded-md border border-slate-800 bg-slate-950/60 px-3 py-2 text-xs transition hover:border-amber-400/50"
                                    >
                                        <div class="min-w-0">
                                            <p
                                                class="truncate font-mono font-medium text-white"
                                            >
                                                {{
                                                    lot.part?.part_number ??
                                                    lot.lot_code
                                                }}
                                            </p>
                                            <p
                                                class="truncate text-[11px] text-slate-400"
                                            >
                                                {{ lot.lot_code }} · DC
                                                {{ lot.date_code ?? '—' }} ·
                                                {{ lot.supplier_code }}
                                            </p>
                                        </div>
                                        <div class="shrink-0 text-right">
                                            <p
                                                class="font-semibold text-amber-400 tabular-nums"
                                            >
                                                {{
                                                    formatMoney(lot.unit_price)
                                                }}
                                            </p>
                                            <p
                                                class="text-[10px] text-slate-400 tabular-nums"
                                            >
                                                {{ formatNumber(lot.quantity) }}
                                                pcs
                                            </p>
                                        </div>
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Trust strip -->
        <section class="border-b border-slate-200 bg-white text-slate-900">
            <div
                class="mx-auto grid max-w-7xl gap-4 px-4 py-5 sm:grid-cols-2 sm:px-6 lg:grid-cols-4"
            >
                <div class="flex items-center gap-3">
                    <Zap class="size-5 shrink-0 text-amber-600" />
                    <div>
                        <p class="text-xs font-semibold text-slate-950">
                            Zero owned inventory
                        </p>
                        <p class="text-[11px] text-slate-600">
                            Pure brokerage, no catalog noise
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <BadgeCheck class="size-5 shrink-0 text-amber-600" />
                    <div>
                        <p class="text-xs font-semibold text-slate-950">
                            Drop-in verification
                        </p>
                        <p class="text-[11px] text-slate-600">
                            Electrical deltas documented
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <LockKeyhole class="size-5 shrink-0 text-amber-600" />
                    <div>
                        <p class="text-xs font-semibold text-slate-950">
                            Anonymous surplus
                        </p>
                        <p class="text-[11px] text-slate-600">
                            Supplier identity NDA-gated
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <ShieldCheck class="size-5 shrink-0 text-amber-600" />
                    <div>
                        <p class="text-xs font-semibold text-slate-950">
                            Counterfeit screened
                        </p>
                        <p class="text-[11px] text-slate-600">
                            COC · Date code · X-Ray · Decap
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Value props -->
        <section class="mx-auto max-w-7xl px-4 py-20 sm:px-6">
            <div class="max-w-2xl">
                <p
                    class="text-xs font-semibold tracking-[0.18em] text-amber-600 uppercase"
                >
                    Why Chipaxia
                </p>
                <h2
                    class="mt-3 text-3xl font-semibold tracking-tight text-slate-950 sm:text-4xl"
                >
                    Purpose-built for the parts standard distribution has
                    abandoned.
                </h2>
                <p
                    class="mt-4 text-sm leading-relaxed text-slate-600 sm:text-base"
                >
                    Legacy electronics do not stop running when a semiconductor
                    manufacturer issues a PCN. We combine engineering
                    cross-references with a discreet, verified supply network so
                    production and field service stay on schedule.
                </p>
            </div>

            <div class="mt-12 grid gap-6 lg:grid-cols-3">
                <div
                    v-for="item in advantages"
                    :key="item.title"
                    class="group rounded-xl border border-slate-200 bg-white p-6 text-slate-900 shadow-sm transition hover:border-amber-400 hover:shadow-md"
                >
                    <div
                        class="flex size-11 items-center justify-center rounded-lg bg-[#0b1220] text-amber-400"
                    >
                        <component :is="item.icon" class="size-5" />
                    </div>
                    <p
                        class="mt-5 text-[11px] font-semibold tracking-[0.16em] text-slate-500 uppercase"
                    >
                        {{ item.eyebrow }}
                    </p>
                    <h3 class="mt-2 text-lg font-semibold text-slate-950">
                        {{ item.title }}
                    </h3>
                    <p class="mt-3 text-sm leading-relaxed text-slate-600">
                        {{ item.body }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Featured parts -->
        <section class="border-y border-slate-200 bg-slate-100/80">
            <div class="mx-auto max-w-7xl px-4 py-20 sm:px-6">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p
                            class="text-xs font-semibold tracking-[0.18em] text-amber-600 uppercase"
                        >
                            Verified Supply Board
                        </p>
                        <h2
                            class="mt-3 text-3xl font-semibold tracking-tight text-slate-950"
                        >
                            Featured EOL &amp; hard-to-find parts
                        </h2>
                        <p class="mt-2 text-sm text-slate-600">
                            Live lots from anonymous OEM excess and screened
                            factory surplus.
                        </p>
                    </div>
                    <Link
                        href="/catalog"
                        class="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-950 transition hover:text-amber-600"
                    >
                        View full catalog
                        <ArrowRight class="size-4" />
                    </Link>
                </div>

                <div
                    class="mt-8 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
                >
                    <div class="overflow-x-auto">
                        <table
                            class="w-full min-w-[820px] text-left text-sm text-slate-900"
                        >
                            <thead
                                class="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold tracking-[0.12em] text-slate-600 uppercase"
                            >
                                <tr>
                                    <th class="px-5 py-3.5">Part Number</th>
                                    <th class="px-5 py-3.5">Manufacturer</th>
                                    <th class="px-5 py-3.5">Lifecycle</th>
                                    <th class="px-5 py-3.5 text-right">
                                        Listed Stock
                                    </th>
                                    <th class="px-5 py-3.5 text-right">
                                        Indicative Price
                                    </th>
                                    <th class="px-5 py-3.5">Drop-In</th>
                                    <th class="px-5 py-3.5 text-right">
                                        Action
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                <tr
                                    v-for="part in props.featured_parts"
                                    :key="part.id"
                                    class="transition hover:bg-slate-50"
                                >
                                    <td class="px-5 py-4">
                                        <Link
                                            :href="`/catalog/${part.id}`"
                                            class="font-mono font-semibold text-slate-950 hover:text-amber-600"
                                        >
                                            {{ part.part_number }}
                                        </Link>
                                        <p
                                            class="mt-0.5 max-w-xs truncate text-xs text-slate-600"
                                        >
                                            {{ part.description }}
                                        </p>
                                    </td>
                                    <td
                                        class="px-5 py-4 text-xs text-slate-600"
                                    >
                                        {{ part.manufacturer }}
                                    </td>
                                    <td class="px-5 py-4">
                                        <StatusPill
                                            kind="lifecycle"
                                            :value="part.lifecycle_status"
                                        />
                                    </td>
                                    <td
                                        class="px-5 py-4 text-right font-medium text-slate-950 tabular-nums"
                                    >
                                        {{ formatNumber(part.total_stock) }}
                                        <span class="text-xs text-slate-500"
                                            >pcs</span
                                        >
                                    </td>
                                    <td
                                        class="px-5 py-4 text-right font-semibold text-slate-950 tabular-nums"
                                    >
                                        {{ formatMoney(part.best_price) }}
                                    </td>
                                    <td class="px-5 py-4">
                                        <span
                                            v-if="part.top_replacement"
                                            class="inline-flex items-center gap-1 font-mono text-xs font-medium text-emerald-800"
                                        >
                                            <GitCompareArrows
                                                class="size-3.5"
                                            />
                                            {{ part.top_replacement }}
                                        </span>
                                        <span
                                            v-else
                                            class="text-xs text-slate-400"
                                            >—</span
                                        >
                                    </td>
                                    <td class="px-5 py-4 text-right">
                                        <Link
                                            :href="`/catalog/${part.id}`"
                                            class="inline-flex items-center gap-1 text-xs font-semibold text-slate-950 hover:text-amber-600"
                                        >
                                            Inspect
                                            <ArrowUpRight class="size-3.5" />
                                        </Link>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>

        <!-- Process -->
        <section class="mx-auto max-w-7xl px-4 py-20 sm:px-6">
            <div class="max-w-2xl">
                <p
                    class="text-xs font-semibold tracking-[0.18em] text-amber-600 uppercase"
                >
                    The Sourcing Workflow
                </p>
                <h2
                    class="mt-3 text-3xl font-semibold tracking-tight text-slate-950"
                >
                    From obsolete MPN to verified delivery in four steps.
                </h2>
            </div>

            <div class="mt-12 grid gap-6 md:grid-cols-2 lg:grid-cols-4">
                <div
                    v-for="item in steps"
                    :key="item.step"
                    class="relative rounded-xl border border-slate-200 bg-white p-6 text-slate-900 shadow-sm"
                >
                    <span
                        class="font-mono text-3xl font-semibold text-amber-600"
                        >{{ item.step }}</span
                    >
                    <h3 class="mt-4 text-base font-semibold text-slate-950">
                        {{ item.title }}
                    </h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">
                        {{ item.body }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Anonymous surplus CTA band -->
        <section class="border-t border-slate-800 bg-[#0b1220] text-white">
            <div
                class="mx-auto grid max-w-7xl items-center gap-10 px-4 py-16 sm:px-6 lg:grid-cols-12"
            >
                <div class="lg:col-span-7">
                    <div
                        class="inline-flex items-center gap-2 rounded border border-amber-400/35 bg-amber-500/15 px-3 py-1 text-[11px] font-semibold tracking-[0.16em] text-amber-300 uppercase"
                    >
                        <Boxes class="size-3.5" />
                        OEM Excess Recovery
                    </div>
                    <h2
                        class="mt-5 text-3xl font-semibold tracking-tight text-white sm:text-4xl"
                    >
                        Turn stranded factory inventory into confidential,
                        traceable supply.
                    </h2>
                    <p
                        class="mt-4 max-w-2xl text-sm leading-relaxed text-slate-300 sm:text-base"
                    >
                        Chipaxia works directly with OEMs and contract
                        manufacturers holding excess, cancelled, or
                        last-time-buy semiconductor stock. Lots are listed under
                        anonymized supplier codes so buyers evaluate the silicon
                        — not the source — until an NDA is in place.
                    </p>
                    <div class="mt-7 flex flex-wrap gap-3">
                        <Link
                            href="/surplus"
                            class="inline-flex items-center gap-2 rounded-md bg-amber-500 px-5 py-2.5 text-sm font-semibold text-slate-950 transition hover:bg-amber-400"
                        >
                            Explore anonymous lots
                            <ArrowUpRight class="size-4" />
                        </Link>
                        <Link
                            href="/model"
                            class="inline-flex items-center gap-2 rounded-md border border-slate-600 bg-slate-900/70 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800"
                        >
                            <FileSearch class="size-4" />
                            Our verification protocol
                        </Link>
                    </div>
                </div>
                <div class="lg:col-span-5">
                    <div
                        class="rounded-xl border border-slate-700 bg-slate-900/90 p-6"
                    >
                        <p
                            class="text-[11px] font-semibold tracking-[0.16em] text-amber-400 uppercase"
                        >
                            Network coverage
                        </p>
                        <div class="mt-5 space-y-4">
                            <div
                                class="flex items-baseline justify-between border-b border-slate-800 pb-3"
                            >
                                <span class="text-sm text-slate-300"
                                    >Tracked part numbers</span
                                >
                                <span
                                    class="text-xl font-semibold text-white tabular-nums"
                                    >{{ props.stats.tracked_parts }}</span
                                >
                            </div>
                            <div
                                class="flex items-baseline justify-between border-b border-slate-800 pb-3"
                            >
                                <span class="text-sm text-slate-300"
                                    >Anonymous supplier codes</span
                                >
                                <span
                                    class="text-xl font-semibold text-white tabular-nums"
                                    >{{ props.stats.anonymous_suppliers }}</span
                                >
                            </div>
                            <div
                                class="flex items-baseline justify-between border-b border-slate-800 pb-3"
                            >
                                <span class="text-sm text-slate-300"
                                    >Sourcing requests processed</span
                                >
                                <span
                                    class="text-xl font-semibold text-white tabular-nums"
                                    >{{ props.stats.sourcing_requests }}</span
                                >
                            </div>
                            <div class="flex items-baseline justify-between">
                                <span class="text-sm text-slate-300"
                                    >Verified drop-in cross-refs</span
                                >
                                <span
                                    class="text-xl font-semibold text-amber-400 tabular-nums"
                                    >{{
                                        props.stats.verified_replacements
                                    }}</span
                                >
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
