<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    CheckCircle2,
    ClipboardList,
    GitCompareArrows,
    LockKeyhole,
    ShieldCheck,
} from '@lucide/vue';
import StatusPill from '@/components/StatusPill.vue';
import { formatDate, formatMoney, formatNumber } from '@/lib/labels';

type RequestItem = {
    id: number;
    reference: string;
    company: string;
    part_number: string;
    manufacturer: string | null;
    quantity: number;
    target_price: string | null;
    needed_by: string | null;
    urgency: string;
    lifecycle_need: string;
    notes: string | null;
    status: string;
};

type ReplacementItem = {
    id: number;
    confidence: string;
    summary: string;
    original_part: { part_number: string } | null;
    replacement_part: {
        id: number;
        part_number: string;
        manufacturer: string;
    } | null;
};

const props = defineProps<{
    request: RequestItem;
    replacements: ReplacementItem[];
}>();
</script>

<template>
    <Head :title="`Request ${props.request.reference} Received — Chipaxia`" />

    <div class="mx-auto max-w-4xl px-4 py-14 sm:px-6">
        <div
            class="rounded-2xl border border-emerald-500/30 bg-card p-8 shadow-sm sm:p-10"
        >
            <div
                class="flex size-12 items-center justify-center rounded-full bg-emerald-500/15 text-emerald-600 dark:text-emerald-400"
            >
                <CheckCircle2 class="size-7" />
            </div>

            <p
                class="mt-6 text-xs font-semibold tracking-[0.18em] text-brand uppercase"
            >
                Sourcing request logged
            </p>
            <h1
                class="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl"
            >
                We're on it, {{ props.request.company }}.
            </h1>
            <p
                class="mt-3 max-w-2xl text-sm leading-relaxed text-muted-foreground sm:text-base"
            >
                Your requirement for
                <span class="font-mono font-semibold text-foreground">{{
                    props.request.part_number
                }}</span>
                has been assigned reference
                <span class="font-mono font-semibold text-foreground">{{
                    props.request.reference
                }}</span
                >. Our engineering desk is now matching it against verified
                anonymous supply and drop-in alternatives.
            </p>

            <div class="mt-8 rounded-xl border border-border bg-panel/60 p-5">
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4"
                >
                    <div>
                        <p
                            class="text-[10px] font-semibold tracking-[0.16em] text-muted-foreground uppercase"
                        >
                            Reference
                        </p>
                        <p
                            class="mt-0.5 font-mono text-lg font-semibold text-foreground"
                        >
                            {{ props.request.reference }}
                        </p>
                    </div>
                    <StatusPill
                        kind="request_status"
                        :value="props.request.status"
                    />
                </div>
                <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <p
                            class="text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            Part Number
                        </p>
                        <p class="mt-1 font-mono text-sm font-semibold">
                            {{ props.request.part_number }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{
                                props.request.manufacturer || 'Manufacturer TBD'
                            }}
                        </p>
                    </div>
                    <div>
                        <p
                            class="text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            Quantity
                        </p>
                        <p class="mt-1 text-sm font-semibold tabular-nums">
                            {{ formatNumber(props.request.quantity) }} pcs
                        </p>
                    </div>
                    <div>
                        <p
                            class="text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            Target Price
                        </p>
                        <p class="mt-1 text-sm font-semibold tabular-nums">
                            {{ formatMoney(props.request.target_price) }}
                        </p>
                    </div>
                    <div>
                        <p
                            class="text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            Needed By
                        </p>
                        <p class="mt-1 text-sm font-semibold">
                            {{ formatDate(props.request.needed_by) }}
                        </p>
                    </div>
                </div>
            </div>

            <div v-if="props.replacements.length" class="mt-8">
                <h2
                    class="flex items-center gap-2 text-sm font-semibold text-foreground"
                >
                    <GitCompareArrows class="size-4 text-brand" />
                    Cross-references already on file
                </h2>
                <div class="mt-3 space-y-2">
                    <Link
                        v-for="item in props.replacements"
                        :key="item.id"
                        :href="`/replacements`"
                        class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card px-4 py-3 text-sm transition hover:border-brand/40"
                    >
                        <span class="flex items-center gap-2">
                            <span
                                class="font-mono text-muted-foreground line-through"
                                >{{ item.original_part?.part_number }}</span
                            >
                            <ArrowRight class="size-3.5 text-brand" />
                            <span
                                class="font-mono font-semibold text-foreground"
                                >{{ item.replacement_part?.part_number }}</span
                            >
                        </span>
                        <StatusPill
                            kind="confidence"
                            :value="item.confidence"
                        />
                    </Link>
                </div>
            </div>

            <div class="mt-8 flex flex-wrap gap-3 border-t border-border pt-6">
                <Link
                    href="/requests"
                    class="inline-flex items-center gap-2 rounded-md bg-brand px-5 py-2.5 text-sm font-semibold text-brand-foreground hover:brightness-95"
                >
                    <ClipboardList class="size-4" />
                    Track in RFQ Workspace
                </Link>
                <Link
                    href="/catalog"
                    class="inline-flex items-center gap-2 rounded-md border border-border px-5 py-2.5 text-sm font-semibold text-foreground hover:bg-muted"
                >
                    Continue browsing catalog
                </Link>
            </div>

            <div
                class="mt-6 flex flex-wrap gap-6 text-xs text-muted-foreground"
            >
                <span class="flex items-center gap-1.5"
                    ><LockKeyhole class="size-4 text-brand" /> Supplier identity
                    NDA-gated</span
                >
                <span class="flex items-center gap-1.5"
                    ><ShieldCheck class="size-4 text-brand" /> Screening &amp;
                    COC documentation</span
                >
            </div>
        </div>
    </div>
</template>
