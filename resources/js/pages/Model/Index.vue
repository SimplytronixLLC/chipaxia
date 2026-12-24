<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    BadgeCheck,
    Boxes,
    Cpu,
    FileSearch,
    GitCompareArrows,
    LockKeyhole,
    ShieldCheck,
    Workflow,
} from '@lucide/vue';

const props = defineProps<{
    stats: {
        tracked_parts: number;
        verified_lots: number;
        verified_replacements: number;
        anonymous_suppliers: number;
        requests_matched: number;
    };
}>();

const pillars = [
    {
        icon: Cpu,
        title: 'Obsolescence-first intelligence',
        body: 'We track PCN and last-time-buy notices, EOL dates, and package transitions for the parts that authorized distribution stops supporting. Every requirement begins with lifecycle context, not a generic stock lookup.',
    },
    {
        icon: GitCompareArrows,
        title: 'Verified drop-in engineering',
        body: 'Where a board can stay unchanged, we supply form-fit-function and pin-compatible cross-references with documented electrical deltas, review status, and technical notes for your component engineering team.',
    },
    {
        icon: Boxes,
        title: 'Zero owned inventory',
        body: 'Chipaxia never buys, warehouses, or resells stock on our own balance sheet. We broker directly from OEM excess rooms, contract-manufacturer surplus, and vetted authorized channels, so there is no inventory risk passed to you.',
    },
    {
        icon: LockKeyhole,
        title: 'Anonymous supply protection',
        body: 'Originating factories and excess holders participate under anonymized supplier codes. This prevents channel conflict and protects commercial relationships while letting buyers evaluate the silicon on its merits.',
    },
];

const verificationSteps = [
    {
        step: '01',
        title: 'Source qualification',
        body: 'Supplier onboarding, chain-of-custody review, and authorization or excess-origin documentation.',
    },
    {
        step: '02',
        title: 'Visual & package inspection',
        body: 'Lot consistency, marking, lead finish, moisture-sensitive bag status, and packaging integrity.',
    },
    {
        step: '03',
        title: 'Authenticity screening',
        body: 'Date-code validation, X-Ray, decapsulation, and sample electrical test for high-risk lots.',
    },
    {
        step: '04',
        title: 'Document release',
        body: 'COC, RoHS, traceability pack, and lab reports provided under NDA or with the purchase order.',
    },
];
</script>

<template>
    <Head title="Our Zero-Inventory Model — Chipaxia" />

    <div class="min-h-screen bg-[#f8f9fb] text-slate-950">
        <!-- Forced dark hero so light/dark layout wrappers cannot wash out text -->
        <section
            class="relative overflow-hidden border-b border-slate-800 bg-[#0b1220] text-white"
        >
            <div class="absolute inset-0 circuit-grid opacity-20" />
            <div class="relative mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:py-20">
                <p
                    class="inline-flex items-center gap-2 text-xs font-semibold tracking-[0.18em] text-amber-400 uppercase"
                >
                    <Workflow class="size-4" />
                    The Chipaxia Model
                </p>
                <h1
                    class="mt-4 max-w-4xl text-4xl leading-[1.1] font-semibold tracking-tight text-white sm:text-5xl"
                >
                    Pure-play brokerage for semiconductors that standard
                    distribution cannot supply.
                </h1>
                <p
                    class="mt-6 max-w-3xl text-base leading-relaxed text-slate-300"
                >
                    Chipaxia is not a catalog aggregator and not a stocking
                    distributor. We are an engineering-led sourcing partner
                    connecting buyers of EOL, obsolete, and hard-to-find parts
                    with verified excess inventory — while protecting the
                    identity of every supplier in the chain.
                </p>
                <div class="mt-9 flex flex-wrap gap-3">
                    <Link
                        href="/rfq"
                        class="inline-flex items-center gap-2 rounded-md bg-amber-500 px-5 py-2.5 text-sm font-semibold text-slate-950 transition hover:bg-amber-400"
                    >
                        Submit a sourcing request
                        <ArrowUpRight class="size-4" />
                    </Link>
                    <Link
                        href="/catalog"
                        class="inline-flex items-center gap-2 rounded-md border border-slate-600 bg-transparent px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-white/10"
                    >
                        Explore verified supply
                    </Link>
                </div>
            </div>
        </section>

        <section class="border-b border-slate-200 bg-white">
            <div
                class="mx-auto grid max-w-7xl grid-cols-2 gap-6 px-4 py-8 sm:px-6 lg:grid-cols-5"
            >
                <div
                    v-for="item in [
                        {
                            label: 'Tracked MPNs',
                            value: props.stats.tracked_parts,
                        },
                        {
                            label: 'Verified lots',
                            value: props.stats.verified_lots,
                        },
                        {
                            label: 'Verified drop-ins',
                            value: props.stats.verified_replacements,
                        },
                        {
                            label: 'Anonymous sources',
                            value: props.stats.anonymous_suppliers,
                        },
                        {
                            label: 'Requests matched',
                            value: props.stats.requests_matched,
                        },
                    ]"
                    :key="item.label"
                >
                    <p
                        class="text-2xl font-semibold text-slate-950 tabular-nums"
                    >
                        {{ item.value }}
                    </p>
                    <p
                        class="mt-1 text-[11px] font-medium tracking-[0.12em] text-slate-500 uppercase"
                    >
                        {{ item.label }}
                    </p>
                </div>
            </div>
        </section>

        <section class="mx-auto max-w-7xl px-4 py-20 sm:px-6">
            <div class="max-w-2xl">
                <p
                    class="text-xs font-semibold tracking-[0.18em] text-amber-600 uppercase"
                >
                    Four Operating Principles
                </p>
                <h2
                    class="mt-3 text-3xl font-semibold tracking-tight text-slate-950"
                >
                    Built around the realities of legacy electronics supply.
                </h2>
            </div>
            <div class="mt-12 grid gap-6 md:grid-cols-2">
                <div
                    v-for="pillar in pillars"
                    :key="pillar.title"
                    class="rounded-xl border border-slate-200 bg-white p-6 text-slate-900 shadow-sm"
                >
                    <div
                        class="flex size-10 items-center justify-center rounded-lg bg-[#0b1220] text-amber-400"
                    >
                        <component :is="pillar.icon" class="size-5" />
                    </div>
                    <h3 class="mt-5 text-lg font-semibold text-slate-950">
                        {{ pillar.title }}
                    </h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">
                        {{ pillar.body }}
                    </p>
                </div>
            </div>
        </section>

        <section
            id="verification"
            class="border-y border-slate-200 bg-slate-100/80 py-20"
        >
            <div class="mx-auto max-w-7xl px-4 sm:px-6">
                <div class="flex flex-wrap items-end justify-between gap-6">
                    <div class="max-w-2xl">
                        <p
                            class="flex items-center gap-2 text-xs font-semibold tracking-[0.18em] text-amber-600 uppercase"
                        >
                            <ShieldCheck class="size-4" />
                            Counterfeit Mitigation
                        </p>
                        <h2
                            class="mt-3 text-3xl font-semibold tracking-tight text-slate-950"
                        >
                            Verification is not optional on aging silicon.
                        </h2>
                        <p class="mt-3 text-sm leading-relaxed text-slate-600">
                            Older date codes and surplus channels require
                            documented inspection. Every lot carries a published
                            verification level and certification set before we
                            present it to a buyer.
                        </p>
                    </div>
                    <div
                        class="inline-flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2.5 text-xs font-semibold text-slate-950"
                    >
                        <BadgeCheck class="size-4 text-amber-600" />
                        AS9120B-aligned workflow
                    </div>
                </div>

                <div class="mt-10 grid gap-5 md:grid-cols-2 lg:grid-cols-4">
                    <div
                        v-for="item in verificationSteps"
                        :key="item.step"
                        class="rounded-xl border border-slate-200 bg-white p-6 text-slate-900 shadow-sm"
                    >
                        <span
                            class="font-mono text-2xl font-semibold text-amber-600"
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
            </div>
        </section>

        <section class="mx-auto max-w-7xl px-4 py-20 sm:px-6">
            <div
                class="grid items-center gap-10 rounded-2xl border border-slate-800 bg-[#0b1220] p-8 text-white sm:p-12 lg:grid-cols-12"
            >
                <div class="lg:col-span-7">
                    <p
                        class="flex items-center gap-2 text-[11px] font-semibold tracking-[0.18em] text-amber-400 uppercase"
                    >
                        <FileSearch class="size-4" />
                        On-Demand Intelligence
                    </p>
                    <h2
                        class="mt-4 text-3xl font-semibold tracking-tight text-white"
                    >
                        Start with an MPN. Leave with a sourcing plan.
                    </h2>
                    <p
                        class="mt-4 max-w-2xl text-sm leading-relaxed text-slate-300"
                    >
                        Our part intelligence lookup surfaces EOL notices,
                        engineering summaries, pin-to-pin replacements, and
                        anonymous excess lots for hard-to-find parts — without
                        forcing you into a distributor account.
                    </p>
                    <div class="mt-6 flex flex-wrap gap-3">
                        <Link
                            href="/catalog"
                            class="inline-flex items-center gap-2 rounded-md bg-amber-500 px-5 py-2.5 text-sm font-semibold text-slate-950 transition hover:bg-amber-400"
                        >
                            Browse sourcing catalog
                            <ArrowUpRight class="size-4" />
                        </Link>
                        <Link
                            href="/replacements"
                            class="inline-flex items-center gap-2 rounded-md border border-slate-600 bg-transparent px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-white/10"
                        >
                            View drop-in cross-references
                        </Link>
                    </div>
                </div>
                <div class="lg:col-span-5">
                    <div
                        class="rounded-xl border border-slate-700 bg-slate-900/90 p-6 text-sm text-slate-200"
                    >
                        <p
                            class="text-[11px] font-semibold tracking-[0.16em] text-amber-400 uppercase"
                        >
                            Buyer / Supplier Separation
                        </p>
                        <ul class="mt-4 space-y-3">
                            <li class="flex items-start gap-2">
                                <ShieldCheck
                                    class="mt-0.5 size-4 shrink-0 text-amber-400"
                                />
                                Buyers see verified lots, date codes, pricing,
                                and certifications.
                            </li>
                            <li class="flex items-start gap-2">
                                <LockKeyhole
                                    class="mt-0.5 size-4 shrink-0 text-amber-400"
                                />
                                Suppliers remain anonymized until NDA or PO
                                release.
                            </li>
                            <li class="flex items-start gap-2">
                                <GitCompareArrows
                                    class="mt-0.5 size-4 shrink-0 text-amber-400"
                                />
                                Drop-in alternatives are surfaced whenever a
                                board redesign can be avoided.
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
