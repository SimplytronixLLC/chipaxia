<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowUpRight,
    BadgeCheck,
    Boxes,
    CalendarClock,
    GitCompareArrows,
    LockKeyhole,
    Quote,
    ShieldCheck,
} from '@lucide/vue';
import StatusPill from '@/components/StatusPill.vue';
import { formatDate, formatMoney, formatNumber } from '@/lib/labels';

type QuoteItem = {
    id: number;
    supplier_code: string;
    source_type: string;
    quantity_available: number;
    unit_price: string;
    lead_time_days: number;
    date_code: string | null;
    is_verified: boolean;
    notes: string | null;
};

type RequestItem = {
    id: number;
    reference: string;
    contact_name: string;
    contact_email: string;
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
    created_at: string | null;
    quotes: QuoteItem[];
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

type LotItem = {
    id: number;
    lot_code: string;
    supplier_code: string;
    quantity: number;
    unit_price: string;
    date_code: string | null;
    certifications: string[];
};

const props = defineProps<{
    request: RequestItem;
    replacements: ReplacementItem[];
    matching_lots: LotItem[];
}>();
</script>

<template>
    <Head
        :title="`${props.request.reference} — ${props.request.part_number} — Chipaxia`"
    />

    <div class="flex flex-col gap-6 p-4 sm:p-6 lg:p-8">
        <div>
            <Link
                href="/requests"
                class="inline-flex items-center gap-1.5 text-xs font-medium text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="size-3.5" />
                Back to sourcing requests
            </Link>

            <div class="mt-5 flex flex-wrap items-start justify-between gap-6">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            class="font-mono text-xs font-semibold text-brand"
                            >{{ props.request.reference }}</span
                        >
                        <StatusPill
                            kind="request_status"
                            :value="props.request.status"
                        />
                        <StatusPill
                            kind="urgency"
                            :value="props.request.urgency"
                        />
                        <StatusPill
                            kind="need"
                            :value="props.request.lifecycle_need"
                        />
                    </div>
                    <h1
                        class="mt-3 font-mono text-3xl font-semibold tracking-tight text-foreground"
                    >
                        {{ props.request.part_number }}
                    </h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ props.request.manufacturer || 'Manufacturer TBD' }} ·
                        Submitted {{ formatDate(props.request.created_at) }} ·
                        {{ props.request.company }}
                    </p>
                </div>
                <Link
                    href="/rfq"
                    class="inline-flex items-center gap-1.5 rounded-md border border-border bg-card px-4 py-2.5 text-xs font-semibold text-foreground hover:bg-muted"
                >
                    Submit another RFQ
                    <ArrowUpRight class="size-4" />
                </Link>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-border bg-card p-4">
                <p
                    class="text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
                >
                    Required Qty
                </p>
                <p class="mt-1 text-xl font-semibold tabular-nums">
                    {{ formatNumber(props.request.quantity) }} pcs
                </p>
            </div>
            <div class="rounded-xl border border-border bg-card p-4">
                <p
                    class="text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
                >
                    Target Unit Price
                </p>
                <p class="mt-1 text-xl font-semibold tabular-nums">
                    {{ formatMoney(props.request.target_price) }}
                </p>
            </div>
            <div class="rounded-xl border border-border bg-card p-4">
                <p
                    class="text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
                >
                    Needed By
                </p>
                <p class="mt-1 text-xl font-semibold">
                    {{ formatDate(props.request.needed_by) }}
                </p>
            </div>
            <div class="rounded-xl border border-border bg-card p-4">
                <p
                    class="text-[10px] tracking-[0.14em] text-muted-foreground uppercase"
                >
                    Anonymous Quotes
                </p>
                <p class="mt-1 text-xl font-semibold text-brand tabular-nums">
                    {{ props.request.quotes.length }}
                </p>
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-12">
            <div class="space-y-6 xl:col-span-8">
                <!-- Anonymous responses -->
                <section class="rounded-xl border border-border bg-card">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-5 py-4"
                    >
                        <h2
                            class="flex items-center gap-2 text-sm font-semibold"
                        >
                            <Quote class="size-4 text-brand" />
                            Anonymous Supply Responses ({{
                                props.request.quotes.length
                            }})
                        </h2>
                        <span
                            class="inline-flex items-center gap-1.5 text-[11px] text-muted-foreground"
                        >
                            <LockKeyhole class="size-3.5 text-brand" />
                            Supplier identity NDA-gated
                        </span>
                    </div>
                    <div
                        v-if="props.request.quotes.length"
                        class="divide-y divide-border"
                    >
                        <div
                            v-for="quote in props.request.quotes"
                            :key="quote.id"
                            class="p-5"
                        >
                            <div
                                class="flex flex-wrap items-start justify-between gap-4"
                            >
                                <div>
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <span
                                            class="font-mono text-sm font-semibold text-foreground"
                                            >{{ quote.supplier_code }}</span
                                        >
                                        <StatusPill
                                            kind="source"
                                            :value="quote.source_type"
                                        />
                                        <StatusPill
                                            v-if="quote.is_verified"
                                            label="Verified"
                                            tone="emerald"
                                        />
                                    </div>
                                    <p
                                        class="mt-2 text-xs text-muted-foreground"
                                    >
                                        {{
                                            formatNumber(
                                                quote.quantity_available,
                                            )
                                        }}
                                        pcs available · Date code
                                        {{ quote.date_code ?? 'TBD' }} ·
                                        {{ quote.lead_time_days }}d lead time
                                    </p>
                                </div>
                                <div class="text-right">
                                    <p
                                        class="text-xl font-semibold text-foreground tabular-nums"
                                    >
                                        {{ formatMoney(quote.unit_price) }}
                                    </p>
                                    <p
                                        class="text-[11px] text-muted-foreground"
                                    >
                                        per piece
                                    </p>
                                </div>
                            </div>
                            <p
                                v-if="quote.notes"
                                class="mt-3 rounded-md border border-border/70 bg-panel/50 px-3 py-2 text-xs leading-relaxed text-muted-foreground"
                            >
                                {{ quote.notes }}
                            </p>
                        </div>
                    </div>
                    <div v-else class="p-10 text-center">
                        <Quote
                            class="mx-auto size-9 text-muted-foreground/50"
                        />
                        <p class="mt-3 text-sm font-medium">
                            Awaiting anonymous supply responses
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Our brokers are actively querying the verified
                            excess network for this MPN.
                        </p>
                    </div>
                </section>

                <!-- Standalone matching lots -->
                <section
                    v-if="props.matching_lots.length"
                    class="rounded-xl border border-border bg-card"
                >
                    <div
                        class="flex items-center gap-2 border-b border-border px-5 py-4"
                    >
                        <Boxes class="size-4 text-brand" />
                        <h2 class="text-sm font-semibold">
                            Standing Lots for {{ props.request.part_number }}
                        </h2>
                    </div>
                    <div class="divide-y divide-border">
                        <Link
                            v-for="lot in props.matching_lots"
                            :key="lot.id"
                            :href="`/surplus/${lot.id}`"
                            class="flex items-center justify-between gap-4 px-5 py-3.5 transition hover:bg-muted/40"
                        >
                            <div>
                                <p class="font-mono text-sm font-semibold">
                                    {{ lot.lot_code }}
                                    <span
                                        class="font-sans text-xs font-normal text-muted-foreground"
                                        >· {{ lot.supplier_code }}</span
                                    >
                                </p>
                                <p class="mt-0.5 text-xs text-muted-foreground">
                                    DC {{ lot.date_code }} ·
                                    {{ formatNumber(lot.quantity) }} pcs ·
                                    {{ lot.certifications.join(' · ') }}
                                </p>
                            </div>
                            <span
                                class="text-sm font-semibold text-brand tabular-nums"
                                >{{ formatMoney(lot.unit_price) }}</span
                            >
                        </Link>
                    </div>
                </section>
            </div>

            <aside class="space-y-5 xl:col-span-4">
                <div
                    class="rounded-xl border border-border bg-ink p-6 text-white"
                >
                    <p
                        class="flex items-center gap-2 text-[11px] font-semibold tracking-[0.18em] text-brand uppercase"
                    >
                        <ShieldCheck class="size-4" />
                        Confidential Handling
                    </p>
                    <h3 class="mt-3 text-lg font-semibold">
                        NDA-gated supplier disclosure
                    </h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-300">
                        Quotes above are presented under anonymous supplier
                        codes. Full chain-of-custody documentation and source
                        identity are released after mutual NDA or at PO.
                    </p>
                    <div
                        class="mt-5 space-y-2 border-t border-slate-700 pt-4 text-xs text-slate-300"
                    >
                        <p class="flex items-center gap-2">
                            <BadgeCheck class="size-4 text-brand" /> COC &amp;
                            date-code traceability
                        </p>
                        <p class="flex items-center gap-2">
                            <CalendarClock class="size-4 text-brand" />
                            {{ formatDate(props.request.needed_by) }} target
                            delivery
                        </p>
                    </div>
                </div>

                <div
                    v-if="props.replacements.length"
                    class="rounded-xl border border-border bg-card p-5"
                >
                    <h3 class="flex items-center gap-2 text-sm font-semibold">
                        <GitCompareArrows class="size-4 text-brand" />
                        Cross-Reference Options
                    </h3>
                    <div class="mt-4 space-y-3">
                        <div
                            v-for="item in props.replacements"
                            :key="item.id"
                            class="rounded-lg border border-border bg-panel/50 p-3.5"
                        >
                            <div class="flex flex-wrap items-center gap-2">
                                <StatusPill
                                    kind="confidence"
                                    :value="item.confidence"
                                />
                            </div>
                            <Link
                                v-if="item.replacement_part"
                                :href="`/catalog/${item.replacement_part.id}`"
                                class="mt-2 inline-block font-mono text-sm font-semibold text-foreground hover:text-brand"
                            >
                                {{ item.replacement_part.part_number }}
                            </Link>
                            <p
                                class="mt-1 text-xs leading-relaxed text-muted-foreground"
                            >
                                {{ item.summary }}
                            </p>
                        </div>
                    </div>
                </div>

                <div class="rounded-xl border border-border bg-card p-5">
                    <h3 class="text-sm font-semibold">Request details</h3>
                    <dl class="mt-3 space-y-2 text-xs">
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Contact</dt>
                            <dd class="font-medium">
                                {{ props.request.contact_name }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Email</dt>
                            <dd class="truncate font-medium">
                                {{ props.request.contact_email }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-2">
                            <dt class="text-muted-foreground">Company</dt>
                            <dd class="font-medium">
                                {{ props.request.company }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="props.request.notes"
                        class="mt-4 border-t border-border pt-3 text-xs leading-relaxed text-muted-foreground"
                    >
                        {{ props.request.notes }}
                    </p>
                </div>
            </aside>
        </div>
    </div>
</template>
