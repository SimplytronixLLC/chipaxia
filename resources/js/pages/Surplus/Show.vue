<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowUpRight,
    Boxes,
    CalendarClock,
    FileCheck2,
    LockKeyhole,
    ShieldCheck,
    Truck,
} from '@lucide/vue';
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
    notes: string | null;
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
    offer: OfferItem;
    other_lots: OfferItem[];
}>();

const conditionLabels: Record<string, string> = {
    factory_sealed: 'Factory Sealed',
    new_original: 'New Original',
    open_reel: 'Open Reel',
    refurbished: 'Screened / Refurbished',
};
</script>

<template>
    <Head
        :title="`${props.offer.part?.part_number ?? props.offer.lot_code} — Lot ${props.offer.lot_code} — Chipaxia`"
    />

    <div class="min-h-screen bg-background text-foreground">
        <div class="border-b border-border bg-panel/70">
            <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
                <Link
                    href="/surplus"
                    class="inline-flex items-center gap-1.5 text-xs font-medium text-muted-foreground transition hover:text-foreground"
                >
                    <ArrowLeft class="size-3.5" />
                    Back to anonymous surplus
                </Link>

                <div
                    class="mt-5 flex flex-wrap items-start justify-between gap-6"
                >
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <StatusPill
                                kind="source"
                                :value="props.offer.source_type"
                            />
                            <StatusPill
                                kind="verification"
                                :value="props.offer.verification_level"
                                :tone="
                                    props.offer.is_verified
                                        ? 'emerald'
                                        : 'amber'
                                "
                            />
                            <span
                                class="font-mono text-xs text-muted-foreground"
                            >
                                Lot {{ props.offer.lot_code }}
                            </span>
                        </div>
                        <h1
                            class="mt-3 font-mono text-3xl font-semibold tracking-tight text-foreground sm:text-4xl"
                        >
                            {{
                                props.offer.part?.part_number ??
                                props.offer.lot_code
                            }}
                        </h1>
                        <p
                            class="mt-2 max-w-2xl text-sm text-muted-foreground sm:text-base"
                        >
                            {{
                                props.offer.part?.description ??
                                'Brokerage lot — full part metadata pending.'
                            }}
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{
                                props.offer.part?.manufacturer ??
                                'Manufacturer TBD'
                            }}
                            <template v-if="props.offer.part?.package_type">
                                · {{ props.offer.part.package_type }}
                            </template>
                        </p>
                    </div>

                    <div class="flex flex-col items-start gap-2 sm:items-end">
                        <div class="sm:text-right">
                            <p
                                class="text-3xl font-semibold text-foreground tabular-nums"
                            >
                                {{ formatMoney(props.offer.unit_price) }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                per piece · indicative
                            </p>
                        </div>
                        <Link
                            v-if="props.offer.part"
                            :href="`/rfq?part=${encodeURIComponent(props.offer.part.part_number)}&qty=${props.offer.moq}&lot=${encodeURIComponent(props.offer.lot_code)}`"
                            class="inline-flex items-center gap-1.5 rounded-md bg-brand px-4 py-2.5 text-xs font-semibold text-brand-foreground transition hover:brightness-95"
                        >
                            Request allocation on this lot
                            <ArrowUpRight class="size-4" />
                        </Link>
                    </div>
                </div>
            </div>
        </div>

        <div
            class="mx-auto grid max-w-7xl gap-8 px-4 py-10 sm:px-6 lg:grid-cols-12"
        >
            <div class="space-y-8 lg:col-span-8">
                <section
                    class="rounded-xl border border-border bg-card p-6 text-card-foreground"
                >
                    <h2
                        class="flex items-center gap-2 text-lg font-semibold text-foreground"
                    >
                        <Boxes class="size-5 text-brand" />
                        Lot Intelligence
                    </h2>
                    <div
                        class="mt-5 grid gap-px overflow-hidden rounded-lg border border-border bg-border sm:grid-cols-2 lg:grid-cols-3"
                    >
                        <div class="bg-card p-4">
                            <p
                                class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                            >
                                Available Quantity
                            </p>
                            <p
                                class="mt-1 text-lg font-semibold text-foreground tabular-nums"
                            >
                                {{ formatNumber(props.offer.quantity) }} pcs
                            </p>
                        </div>
                        <div class="bg-card p-4">
                            <p
                                class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                            >
                                Minimum Order
                            </p>
                            <p
                                class="mt-1 text-lg font-semibold text-foreground tabular-nums"
                            >
                                {{ formatNumber(props.offer.moq) }} pcs
                            </p>
                        </div>
                        <div class="bg-card p-4">
                            <p
                                class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                            >
                                Date Code
                            </p>
                            <p
                                class="mt-1 font-mono text-lg font-semibold text-foreground"
                            >
                                {{ props.offer.date_code ?? 'On request' }}
                            </p>
                        </div>
                        <div class="bg-card p-4">
                            <p
                                class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                            >
                                Condition
                            </p>
                            <p class="mt-1 text-sm font-medium text-foreground">
                                {{
                                    conditionLabels[props.offer.condition] ??
                                    props.offer.condition
                                }}
                            </p>
                        </div>
                        <div class="bg-card p-4">
                            <p
                                class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                            >
                                Logistics Region
                            </p>
                            <p class="mt-1 text-sm font-medium text-foreground">
                                {{
                                    props.offer.region ?? 'Global / On request'
                                }}
                            </p>
                        </div>
                        <div class="bg-card p-4">
                            <p
                                class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                            >
                                Dispatch Lead Time
                            </p>
                            <p class="mt-1 text-sm font-medium text-foreground">
                                {{ props.offer.lead_time_days }} business days
                            </p>
                        </div>
                    </div>

                    <div v-if="props.offer.certifications.length" class="mt-6">
                        <p
                            class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            Authentication &amp; Documentation
                        </p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <span
                                v-for="cert in props.offer.certifications"
                                :key="cert"
                                class="inline-flex items-center gap-1.5 rounded-md border border-emerald-600/25 bg-emerald-500/10 px-2.5 py-1 text-xs font-medium text-emerald-900 dark:text-emerald-200"
                            >
                                <FileCheck2 class="size-3.5" />
                                {{ cert }}
                            </span>
                        </div>
                    </div>

                    <p
                        v-if="props.offer.notes"
                        class="mt-6 text-sm leading-relaxed text-muted-foreground"
                    >
                        {{ props.offer.notes }}
                    </p>
                </section>

                <section v-if="props.other_lots.length">
                    <h2 class="text-lg font-semibold text-foreground">
                        Other lots for
                        {{
                            props.offer.part?.part_number ??
                            props.offer.lot_code
                        }}
                    </h2>
                    <div class="mt-4 space-y-3">
                        <Link
                            v-for="lot in props.other_lots"
                            :key="lot.id"
                            :href="`/surplus/${lot.id}`"
                            class="flex items-center justify-between gap-4 rounded-lg border border-border bg-card p-4 text-card-foreground transition hover:border-brand/50"
                        >
                            <div>
                                <div class="flex items-center gap-2">
                                    <span
                                        class="font-mono text-sm font-semibold text-foreground"
                                        >{{ lot.lot_code }}</span
                                    >
                                    <StatusPill
                                        kind="source"
                                        :value="lot.source_type"
                                    />
                                </div>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ lot.supplier_code }}
                                    <template v-if="lot.date_code">
                                        · DC {{ lot.date_code }}</template
                                    >
                                    · {{ formatNumber(lot.quantity) }} pcs
                                </p>
                            </div>
                            <p
                                class="text-sm font-semibold text-foreground tabular-nums"
                            >
                                {{ formatMoney(lot.unit_price) }}
                            </p>
                        </Link>
                    </div>
                </section>
            </div>

            <aside class="space-y-5 lg:col-span-4">
                <div
                    class="rounded-xl border border-slate-800 bg-ink p-6 text-white"
                >
                    <p
                        class="flex items-center gap-2 text-[11px] font-semibold tracking-[0.18em] text-brand uppercase"
                    >
                        <LockKeyhole class="size-4" />
                        Anonymized Supply
                    </p>
                    <h3 class="mt-3 text-xl font-semibold text-white">
                        Supplier {{ props.offer.supplier_code }}
                    </h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-300">
                        The source identity is withheld to protect OEM and
                        contract-manufacturer confidentiality. Full
                        chain-of-custody paperwork and supplier details are
                        released after mutual NDA or at purchase order.
                    </p>
                    <Link
                        v-if="props.offer.part"
                        :href="`/rfq?part=${encodeURIComponent(props.offer.part.part_number)}&qty=${props.offer.moq}&lot=${encodeURIComponent(props.offer.lot_code)}`"
                        class="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-md bg-brand px-4 py-2.5 text-sm font-semibold text-brand-foreground transition hover:brightness-95"
                    >
                        Inquire under NDA
                        <ArrowUpRight class="size-4" />
                    </Link>
                    <div
                        class="mt-5 space-y-2 border-t border-slate-700 pt-4 text-xs text-slate-200"
                    >
                        <template v-if="props.offer.is_verified">
                            <p class="flex items-center gap-2">
                                <ShieldCheck class="size-4 text-brand" />
                                Counterfeit-mitigated handling
                            </p>
                            <p class="flex items-center gap-2">
                                <CalendarClock class="size-4 text-brand" />
                                Date-code verified prior to release
                            </p>
                        </template>
                        <p v-else class="flex items-center gap-2">
                            <ShieldCheck class="size-4 text-brand" /> Not yet
                            verified
                        </p>
                        <p class="flex items-center gap-2">
                            <Truck class="size-4 text-brand" /> Shipped from
                            {{ props.offer.region ?? 'location on request' }}
                        </p>
                    </div>
                </div>

                <div
                    class="rounded-xl border border-border bg-card p-5 text-card-foreground"
                >
                    <h3 class="text-sm font-semibold text-foreground">
                        Network sourcing commitment
                    </h3>
                    <p
                        class="mt-2 text-xs leading-relaxed text-muted-foreground"
                    >
                        This lot is sourced through our supplier network. We
                        broker excess directly between the originating factory
                        or authorized channel and your organization.
                    </p>
                    <Link
                        href="/model"
                        class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-foreground transition hover:text-brand"
                    >
                        How our model works <ArrowUpRight class="size-3.5" />
                    </Link>
                </div>
            </aside>
        </div>
    </div>
</template>
