<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    ArrowUpRight,
    BadgeCheck,
    Bookmark,
    CalendarClock,
    Cpu,
    FileCheck2,
    GitCompareArrows,
    Layers,
    LockKeyhole as LockIcon,
    ShieldCheck,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import StatusPill from '@/components/StatusPill.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { formatDate, formatMoney, formatNumber } from '@/lib/labels';

type PartItem = {
    id: number;
    part_number: string;
    manufacturer: string;
    category: string;
    description: string;
    package_type: string | null;
    lifecycle_status: string;
    eol_date: string | null;
    rohs_compliant: boolean | null;
    lead_time_weeks: number | null;
    typical_price: string | null;
    datasheet_url: string | null;
    image_url: string | null;
    specifications?: Record<string, string>;
    specs_source?: string | null;
    sourcing_note: string | null;
    offer_count: number;
    verified_offer_count: number;
    total_stock: number;
    planning_quantity?: number | null;
    best_price: string | null;
    replacement_count: number;
    is_saved: boolean;
};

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
};

type ReplacementItem = {
    id: number;
    compatibility: string;
    confidence: string;
    summary: string;
    technical_notes: string | null;
    verified_by: string | null;
    verified_at: string | null;
    original_part: { part_number: string; manufacturer: string } | null;
    replacement_part: {
        id: number;
        part_number: string;
        manufacturer: string;
        lifecycle_status: string;
        typical_price: string | null;
        available_stock: number;
    } | null;
};

type SpecComparison = Record<
    string,
    { original: string | null; candidate: string | null; status: string }
>;

const props = defineProps<{
    part: PartItem;
    offers: OfferItem[];
    replacements: ReplacementItem[];
    required_quantity: number;
    ordering_variants: {
        part_id: number;
        part_number: string;
        manufacturer: string;
        stock: number;
        lead_time_days: number | null;
        rank: number;
        coverage: number;
        spec_comparison: SpecComparison;
        distributor_inventory: {
            provider: string;
            quantity: number | null;
            moq: number | null;
            checked_at: string;
            fresh: boolean;
        }[];
    }[];
    discovered_alternates: {
        id: number;
        part_id: number;
        part_number: string;
        manufacturer: string;
        package_type: string | null;
        spec_comparison: SpecComparison;
        stock: number;
        price: string | null;
    }[];
    used_as_replacement: ReplacementItem[];
    related_parts: PartItem[];
}>();

const requestedQuantity = ref(props.required_quantity ?? 100);
const updateQuantity = () =>
    router.get(
        `/catalog/${props.part.id}`,
        { qty: requestedQuantity.value },
        { preserveScroll: true },
    );

const user = computed(() => usePage().props.auth.user);
const rfqHref = computed(
    () => `/rfq?part=${encodeURIComponent(props.part.part_number)}&qty=100`,
);

const rohsLabel = computed(() => {
    if (props.part.rohs_compliant === null) {
        return 'Not published';
    }

    return props.part.rohs_compliant ? 'RoHS compliant' : 'Non-RoHS';
});

const specEntries = computed(() =>
    Object.entries(props.part.specifications ?? {}),
);
const previewSpecs = computed(() => specEntries.value.slice(0, 4));
const fullSpecs = computed<[string, string][]>(() => [
    ['Manufacturer', props.part.manufacturer],
    ['Category', props.part.category],
    ['Package', props.part.package_type ?? '—'],
    ['Lifecycle', props.part.lifecycle_status.toUpperCase()],
    ['EOL Date / Notice', formatDate(props.part.eol_date)],
    [
        'Typical OEM Lead Time',
        props.part.lead_time_weeks
            ? `${props.part.lead_time_weeks} weeks`
            : 'Not published',
    ],
    ['RoHS Status', rohsLabel.value],
    ...specEntries.value,
]);

const toggleWatch = () => {
    router.post(
        `/catalog/${props.part.id}/watch`,
        {},
        { preserveScroll: true },
    );
};
</script>

<template>
    <Head :title="`${props.part.part_number} — Chipaxia`" />

    <div class="border-b border-border bg-panel/60">
        <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
            <Link
                href="/catalog"
                class="inline-flex items-center gap-1.5 text-xs font-medium text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="size-3.5" />
                Back to sourcing catalog
            </Link>

            <div class="mt-5 flex flex-wrap items-start justify-between gap-6">
                <div>
                    <div class="flex flex-wrap items-center gap-3">
                        <StatusPill
                            kind="lifecycle"
                            :value="props.part.lifecycle_status"
                        />
                        <span
                            class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            <a
                                v-if="
                                    props.part.manufacturer &&
                                    !props.part.manufacturer.includes('/')
                                "
                                :href="
                                    '/directory/manufacturers/' +
                                    encodeURIComponent(props.part.manufacturer)
                                "
                                class="hover:underline"
                                >{{ props.part.manufacturer }}</a
                            >
                            <span v-else>{{ props.part.manufacturer }}</span>
                        </span>
                        <span
                            v-if="props.part.rohs_compliant"
                            class="inline-flex items-center gap-1 rounded border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 uppercase dark:text-emerald-300"
                        >
                            <BadgeCheck class="size-3" /> RoHS
                        </span>
                    </div>
                    <h1
                        class="mt-3 font-mono text-3xl font-semibold tracking-tight text-foreground sm:text-4xl"
                    >
                        {{ props.part.part_number }}
                    </h1>
                    <p
                        class="mt-2 max-w-3xl text-sm text-muted-foreground sm:text-base"
                    >
                        {{ props.part.description }}
                    </p>
                </div>

                <div class="flex gap-2">
                    <button
                        v-if="user"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-md border border-border bg-card px-3.5 py-2.5 text-xs font-semibold text-foreground hover:bg-muted"
                        @click="toggleWatch"
                    >
                        <Bookmark
                            class="size-4"
                            :class="
                                props.part.is_saved
                                    ? 'fill-brand text-brand'
                                    : ''
                            "
                        />
                        {{ props.part.is_saved ? 'Watching' : 'Watch part' }}
                    </button>
                    <a
                        v-if="props.part.datasheet_url"
                        :href="props.part.datasheet_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 rounded-md border border-border bg-card px-3.5 py-2.5 text-xs font-semibold text-foreground hover:bg-muted"
                    >
                        <FileCheck2 class="size-4 text-brand" />
                        Datasheet
                        <ArrowUpRight class="size-3.5" />
                    </a>
                    <Link
                        :href="rfqHref"
                        class="inline-flex items-center gap-1.5 rounded-md bg-brand px-4 py-2.5 text-xs font-semibold text-brand-foreground hover:brightness-95"
                    >
                        Request supply for this MPN
                        <ArrowUpRight class="size-4" />
                    </Link>
                </div>
            </div>

            <div class="mt-7 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-lg border border-border bg-card p-4">
                    <p
                        class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        Network Availability
                    </p>
                    <p
                        class="mt-1 text-xl font-semibold text-foreground tabular-nums"
                    >
                        {{
                            props.part.total_stock ||
                            props.part.planning_quantity
                                ? formatNumber(
                                      props.part.total_stock ||
                                          props.part.planning_quantity ||
                                          0,
                                  ) + ' pcs'
                                : 'Quantity on request'
                        }}
                        <span
                            v-if="
                                props.part.total_stock ||
                                props.part.planning_quantity
                            "
                            class="block text-xs font-normal text-muted-foreground"
                            >Subject to confirmation</span
                        >
                    </p>
                </div>
                <div class="rounded-lg border border-border bg-card p-4">
                    <p
                        class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        Indicative Price
                    </p>
                    <p
                        class="mt-1 text-xl font-semibold text-foreground tabular-nums"
                    >
                        {{ formatMoney(props.part.best_price) }}
                    </p>
                </div>
                <div class="rounded-lg border border-border bg-card p-4">
                    <p
                        class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        Anonymous lots
                    </p>
                    <p
                        class="mt-1 text-xl font-semibold text-foreground tabular-nums"
                    >
                        {{ props.part.offer_count }}
                    </p>
                </div>
                <div class="rounded-lg border border-border bg-card p-4">
                    <p
                        class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        Drop-in options
                    </p>
                    <p
                        class="mt-1 text-xl font-semibold text-brand tabular-nums"
                    >
                        {{ props.part.replacement_count }}
                    </p>
                </div>
            </div>
        </div>
    </div>

    <div
        class="mx-auto grid max-w-7xl gap-8 px-4 py-10 sm:px-6 lg:grid-cols-12"
    >
        <div class="space-y-10 lg:col-span-8">
            <!-- Specifications -->
            <section>
                <h2
                    class="flex items-center gap-2 text-lg font-semibold text-foreground"
                >
                    <Cpu class="size-5 text-brand" />
                    Part Specifications &amp; Lifecycle
                </h2>
                <div
                    class="mt-4 grid gap-px overflow-hidden rounded-xl border border-border bg-border sm:grid-cols-2"
                >
                    <div class="bg-card p-4">
                        <p
                            class="text-[11px] tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            Category
                        </p>
                        <p class="mt-1 text-sm font-medium">
                            {{ props.part.category }}
                        </p>
                    </div>
                    <div class="bg-card p-4">
                        <p
                            class="text-[11px] tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            Package
                        </p>
                        <p class="mt-1 text-sm font-medium">
                            {{ props.part.package_type ?? '—' }}
                        </p>
                    </div>
                    <div class="bg-card p-4">
                        <p
                            class="text-[11px] tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            EOL Date / Notice
                        </p>
                        <p class="mt-1 text-sm font-medium">
                            {{ formatDate(props.part.eol_date) }}
                        </p>
                    </div>
                    <div class="bg-card p-4">
                        <p
                            class="text-[11px] tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            Typical OEM Lead Time
                        </p>
                        <p class="mt-1 text-sm font-medium">
                            {{
                                props.part.lead_time_weeks
                                    ? `${props.part.lead_time_weeks} weeks`
                                    : 'Not published'
                            }}
                        </p>
                    </div>
                    <div class="bg-card p-4">
                        <p
                            class="text-[11px] tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            Reference Price
                        </p>
                        <p class="mt-1 text-sm font-medium tabular-nums">
                            {{ formatMoney(props.part.typical_price) }}
                        </p>
                    </div>
                    <div class="bg-card p-4">
                        <p
                            class="text-[11px] tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            RoHS Status
                        </p>
                        <p class="mt-1 text-sm font-medium">{{ rohsLabel }}</p>
                    </div>
                </div>
                <p
                    v-if="props.part.sourcing_note"
                    class="mt-4 rounded-lg border border-amber-500/25 bg-amber-500/8 p-4 text-sm leading-relaxed text-amber-900 dark:text-amber-200"
                >
                    <strong class="font-semibold"
                        >Sourcing intelligence:</strong
                    >
                    {{ props.part.sourcing_note }}
                </p>

                <div class="mt-6">
                    <h3
                        v-if="specEntries.length"
                        class="text-sm font-semibold text-foreground"
                    >
                        Parametric Specifications
                    </h3>
                    <div
                        v-if="specEntries.length"
                        class="mt-3 grid gap-px overflow-hidden rounded-xl border border-border bg-border sm:grid-cols-2"
                    >
                        <div
                            v-for="[key, val] in previewSpecs"
                            :key="key"
                            class="bg-card p-3.5"
                        >
                            <p
                                class="text-[11px] tracking-[0.1em] text-muted-foreground uppercase"
                            >
                                {{ key }}
                            </p>
                            <p class="mt-1 text-sm font-medium text-foreground">
                                {{ val }}
                            </p>
                        </div>
                    </div>

                    <p
                        v-if="props.part.specs_source"
                        class="mt-2 text-xs text-muted-foreground"
                    >
                        Specification data includes information from
                        {{ props.part.specs_source }}.
                    </p>

                    <Dialog>
                        <DialogTrigger as-child>
                            <button
                                type="button"
                                class="mt-3 inline-flex items-center gap-1.5 rounded-md border border-border bg-card px-3.5 py-2.5 text-xs font-semibold text-foreground hover:bg-muted"
                            >
                                View full specs
                                <ArrowUpRight class="size-3.5" />
                            </button>
                        </DialogTrigger>
                        <DialogContent
                            class="max-h-[85vh] overflow-y-auto sm:max-w-2xl"
                        >
                            <DialogHeader>
                                <DialogTitle class="font-mono">{{
                                    props.part.part_number
                                }}</DialogTitle>
                                <DialogDescription>{{
                                    props.part.description
                                }}</DialogDescription>
                            </DialogHeader>
                            <dl
                                class="divide-y divide-border rounded-lg border border-border"
                            >
                                <div
                                    v-for="[key, val] in fullSpecs"
                                    :key="key"
                                    class="grid grid-cols-2 gap-4 px-4 py-2.5 text-sm"
                                >
                                    <dt class="text-muted-foreground">
                                        {{ key }}
                                    </dt>
                                    <dd
                                        class="font-medium break-words text-foreground"
                                    >
                                        {{ val }}
                                    </dd>
                                </div>
                            </dl>
                        </DialogContent>
                    </Dialog>
                </div>
            </section>

            <!-- Anonymous stock offers -->
            <section id="offers">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2
                        class="flex items-center gap-2 text-lg font-semibold text-foreground"
                    >
                        <Layers class="size-5 text-brand" />
                        Anonymous Lots ({{ props.offers.length }})
                    </h2>
                    <span
                        class="inline-flex items-center gap-1.5 text-xs text-muted-foreground"
                    >
                        <LockIcon /> Supplier identity released under NDA
                    </span>
                </div>

                <div class="mt-4 space-y-3">
                    <div
                        v-for="offer in props.offers"
                        :key="offer.id"
                        class="rounded-xl border border-border bg-card p-5 transition hover:border-brand/40"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-4"
                        >
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <Link
                                        :href="`/surplus/${offer.id}`"
                                        class="font-mono text-sm font-semibold text-foreground hover:text-brand"
                                    >
                                        {{ offer.lot_code }}
                                    </Link>
                                    <StatusPill
                                        kind="source"
                                        :value="offer.source_type"
                                    />
                                    <StatusPill
                                        kind="verification"
                                        :value="offer.verification_level"
                                        :tone="
                                            offer.is_verified
                                                ? 'emerald'
                                                : 'amber'
                                        "
                                    />
                                </div>
                                <p
                                    class="mt-2 font-mono text-xs text-muted-foreground"
                                >
                                    {{ offer.supplier_code }} ·
                                    {{ offer.region }} · Date code
                                    {{ offer.date_code }}
                                </p>
                            </div>
                            <div class="text-right">
                                <p
                                    class="text-lg font-semibold text-foreground tabular-nums"
                                >
                                    {{ formatMoney(offer.unit_price) }}
                                    <span
                                        class="text-xs font-normal text-muted-foreground"
                                        >/ pc</span
                                    >
                                </p>
                                <p
                                    class="text-xs text-muted-foreground tabular-nums"
                                >
                                    {{ formatNumber(offer.quantity) }} pcs · MOQ
                                    {{ offer.moq }} ·
                                    {{ offer.lead_time_days }}d lead
                                </p>
                            </div>
                        </div>
                        <div
                            class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3"
                        >
                            <div class="flex flex-wrap gap-1.5">
                                <span
                                    v-for="cert in offer.certifications"
                                    :key="cert"
                                    class="inline-flex items-center gap-1 rounded border border-border bg-muted/60 px-2 py-0.5 text-[10px] font-medium text-muted-foreground"
                                >
                                    <FileCheck2
                                        class="size-3 text-emerald-600"
                                    />
                                    {{ cert }}
                                </span>
                            </div>
                            <Link
                                :href="`/rfq?part=${encodeURIComponent(props.part.part_number)}&qty=${offer.moq}&lot=${encodeURIComponent(offer.lot_code)}`"
                                class="inline-flex items-center gap-1 text-xs font-semibold text-foreground hover:text-brand"
                            >
                                Inquire on this lot
                                <ArrowUpRight class="size-3.5" />
                            </Link>
                        </div>
                    </div>

                    <div
                        v-if="props.offers.length === 0"
                        class="rounded-xl border border-dashed border-border p-8 text-center"
                    >
                        <p class="text-sm font-medium text-foreground">
                            No standing lots for this MPN
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Our brokers can activate a targeted search across
                            the anonymous supply network.
                        </p>
                    </div>
                </div>
            </section>

            <!-- Drop-in replacements -->
            <section id="replacements">
                <h2
                    class="flex items-center gap-2 text-lg font-semibold text-foreground"
                >
                    <GitCompareArrows class="size-5 text-brand" />
                    Drop-in Replacements &amp; Cross-References ({{
                        props.replacements.length
                    }})
                </h2>

                <div class="mt-4 space-y-3">
                    <div
                        v-for="item in props.replacements"
                        :key="item.id"
                        class="rounded-xl border border-border bg-card p-5"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <StatusPill
                                kind="confidence"
                                :value="item.confidence"
                            />
                            <StatusPill
                                :value="item.compatibility.replaceAll('_', ' ')"
                                tone="neutral"
                            />
                            <span
                                v-if="item.verified_at"
                                class="text-[11px] text-muted-foreground"
                            >
                                Reviewed {{ item.verified_at }}
                            </span>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <span
                                class="font-mono text-sm text-muted-foreground line-through"
                            >
                                {{ item.original_part?.part_number }}
                            </span>
                            <ArrowRight class="size-4 text-brand" />
                            <Link
                                v-if="item.replacement_part"
                                :href="`/catalog/${item.replacement_part.id}`"
                                class="font-mono text-base font-semibold text-foreground hover:text-brand"
                            >
                                {{ item.replacement_part.part_number }}
                            </Link>
                            <StatusPill
                                v-if="item.replacement_part"
                                kind="lifecycle"
                                :value="item.replacement_part.lifecycle_status"
                            />
                        </div>
                        <p class="mt-3 text-sm font-medium text-foreground">
                            {{ item.summary }}
                        </p>
                        <p
                            v-if="item.technical_notes"
                            class="mt-1.5 text-sm leading-relaxed text-muted-foreground"
                        >
                            {{ item.technical_notes }}
                        </p>
                    </div>

                    <div
                        v-if="
                            props.replacements.length === 0 &&
                            props.discovered_alternates.length === 0 &&
                            !props.ordering_variants?.length
                        "
                        class="rounded-xl border border-dashed border-border p-8 text-center text-sm text-muted-foreground"
                    >
                        No cross-references published for this part yet. Request
                        an engineering cross-reference through the RFQ form.
                    </div>
                </div>
                <div
                    v-if="props.ordering_variants?.length"
                    class="mt-6 space-y-3"
                >
                    <h3 class="text-sm font-semibold">
                        Ordering &amp; packaging alternatives
                    </h3>
                    <p class="text-sm text-muted-foreground">
                        Known ordering-code matches. Confirm packing, MOQ and
                        assembly requirements before BOM substitution. Catalog
                        stock includes verified, non-demo lots only. Distributor
                        stock is reported separately and is not reserved.
                    </p>
                    <form
                        class="flex items-end gap-2"
                        @submit.prevent="updateQuantity"
                    >
                        <label class="text-sm"
                            >Required quantity
                            <input
                                v-model.number="requestedQuantity"
                                type="number"
                                min="1"
                                max="100000000"
                                required
                                class="block rounded border border-border bg-card p-2"
                            />
                        </label>
                        <button
                            type="submit"
                            class="rounded border border-border px-3 py-2 text-sm"
                        >
                            Rank alternatives
                        </button>
                    </form>
                    <div
                        v-for="variant in props.ordering_variants"
                        :key="variant.part_id"
                        class="rounded-xl border border-border bg-card p-4"
                    >
                        <Link
                            :href="`/catalog/${variant.part_id}`"
                            class="block font-mono font-semibold hover:text-brand"
                            >{{ variant.part_number }}</Link
                        >
                        <p class="text-sm text-muted-foreground">
                            {{ variant.manufacturer }}
                        </p>
                        <p class="mt-2 text-sm">
                            {{
                                variant.stock > 0
                                    ? formatNumber(variant.stock) +
                                      ' pcs verified listed stock'
                                    : 'No verified stock listed'
                            }}<span v-if="variant.lead_time_days !== null">
                                · Lead time from
                                {{ variant.lead_time_days }} days</span
                            >
                        </p>
                        <p class="mt-2 text-sm font-medium">
                            {{
                                variant.rank === 0
                                    ? 'Catalog lot covers requested quantity'
                                    : variant.rank === 1
                                      ? 'Distributor reports sufficient quantity and MOQ'
                                      : variant.rank === 2
                                        ? 'Partial availability or MOQ unconfirmed'
                                        : 'No current positive availability confirmed'
                            }}
                        </p>
                        <p
                            v-for="snapshot in variant.distributor_inventory"
                            :key="snapshot.provider"
                            class="mt-1 text-sm text-muted-foreground"
                        >
                            {{ snapshot.provider }}:
                            {{
                                snapshot.quantity === null
                                    ? 'Quantity unknown'
                                    : formatNumber(snapshot.quantity) + ' pcs'
                            }}
                            · {{ snapshot.fresh ? 'Reported' : 'Stale' }} ·
                            {{ snapshot.checked_at }} · MOQ
                            {{ snapshot.moq ?? 'unknown' }}
                        </p>
                        <details class="mt-3 text-sm" open>
                            <summary class="cursor-pointer font-medium">
                                Technical specification comparison
                            </summary>
                            <div class="mt-2 overflow-x-auto">
                                <table class="w-full text-left text-xs">
                                    <thead>
                                        <tr class="border-b border-border">
                                            <th class="p-2">Specification</th>
                                            <th class="p-2">Original</th>
                                            <th class="p-2">Alternative</th>
                                            <th class="p-2">Comparison</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="(
                                                spec, name
                                            ) in variant.spec_comparison"
                                            :key="name"
                                            class="border-b border-border"
                                        >
                                            <td class="p-2 capitalize">
                                                {{ name }}
                                            </td>
                                            <td class="p-2">
                                                {{
                                                    spec.original ??
                                                    'Not published'
                                                }}
                                            </td>
                                            <td class="p-2">
                                                {{
                                                    spec.candidate ??
                                                    'Not published'
                                                }}
                                            </td>
                                            <td class="p-2">
                                                {{ spec.status }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                                <p
                                    v-if="
                                        !Object.keys(variant.spec_comparison)
                                            .length
                                    "
                                    class="p-2 text-muted-foreground"
                                >
                                    No public comparison specifications
                                    available.
                                </p>
                            </div>
                        </details>
                        <Link
                            :href="`/rfq?part=${encodeURIComponent(variant.part_number)}&qty=${props.required_quantity}`"
                            class="mt-2 inline-block text-sm font-semibold text-brand"
                            >Request quote</Link
                        >
                    </div>
                </div>
                <div
                    v-if="props.discovered_alternates.length"
                    class="mt-6 space-y-3"
                >
                    <h3 class="text-sm font-semibold">
                        Automatically discovered potential alternatives
                    </h3>
                    <p class="text-sm text-muted-foreground">
                        Engineering review required. These are catalog matches,
                        not verified drop-ins. Confirm pinout, footprint and
                        electrical limits before use.
                    </p>
                    <div
                        v-for="alternate in props.discovered_alternates"
                        :key="alternate.id"
                        class="rounded-xl border border-border bg-card p-4"
                    >
                        <StatusPill
                            kind="confidence"
                            value="engineering_review"
                        />
                        <Link
                            :href="`/catalog/${alternate.part_id}`"
                            class="mt-2 block font-mono font-semibold hover:text-brand"
                            >{{ alternate.part_number }}</Link
                        >
                        <p class="text-sm text-muted-foreground">
                            {{ alternate.manufacturer }} ·
                            {{ alternate.package_type }}
                        </p>
                        <p class="mt-2 text-sm">
                            Listed stock:
                            {{ formatNumber(alternate.stock) }} pcs · Indicative
                            price: {{ formatMoney(alternate.price) }}
                        </p>
                        <details class="mt-3 text-sm" open>
                            <summary class="cursor-pointer font-medium">
                                Technical specification comparison
                            </summary>
                            <div class="mt-2 overflow-x-auto">
                                <table class="w-full text-left text-xs">
                                    <thead>
                                        <tr class="border-b border-border">
                                            <th class="p-2">Specification</th>
                                            <th class="p-2">Original</th>
                                            <th class="p-2">Alternative</th>
                                            <th class="p-2">Comparison</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="(
                                                spec, name
                                            ) in alternate.spec_comparison"
                                            :key="name"
                                            class="border-b border-border"
                                        >
                                            <td class="p-2 capitalize">
                                                {{ name }}
                                            </td>
                                            <td class="p-2">
                                                {{
                                                    spec.original ??
                                                    'Not published'
                                                }}
                                            </td>
                                            <td class="p-2">
                                                {{
                                                    spec.candidate ??
                                                    'Not published'
                                                }}
                                            </td>
                                            <td class="p-2">
                                                {{ spec.status }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                                <p
                                    v-if="
                                        !Object.keys(alternate.spec_comparison)
                                            .length
                                    "
                                    class="p-2 text-muted-foreground"
                                >
                                    No public comparison specifications
                                    available.
                                </p>
                            </div>
                        </details>
                    </div>
                </div>
            </section>

            <!-- Related parts -->
            <section v-if="props.related_parts.length">
                <h2 class="text-lg font-semibold text-foreground">
                    Related {{ props.part.category }} parts
                </h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <Link
                        v-for="related in props.related_parts"
                        :key="related.id"
                        :href="`/catalog/${related.id}`"
                        class="flex items-center justify-between gap-3 rounded-lg border border-border bg-card p-4 transition hover:border-brand/40"
                    >
                        <div class="min-w-0">
                            <p
                                class="truncate font-mono text-sm font-semibold text-foreground"
                            >
                                {{ related.part_number }}
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ related.manufacturer }}
                            </p>
                        </div>
                        <StatusPill
                            kind="lifecycle"
                            :value="related.lifecycle_status"
                        />
                    </Link>
                </div>
            </section>
        </div>

        <!-- Sidebar -->
        <aside class="space-y-5 lg:col-span-4">
            <!-- Supplier photos usually ship on white, so the frame is white in both themes -->
            <div
                class="overflow-hidden rounded-xl border border-border lg:mt-11 lg:h-[13.875rem]"
                :class="props.part.image_url ? 'bg-white' : 'bg-card'"
            >
                <div
                    class="flex aspect-[4/3] items-center justify-center p-4 lg:aspect-auto lg:h-full lg:p-3"
                >
                    <img
                        v-if="props.part.image_url"
                        :src="props.part.image_url"
                        :alt="`${props.part.part_number} product image`"
                        class="h-full w-full object-contain"
                        loading="lazy"
                    />
                    <div
                        v-else
                        class="flex flex-col items-center gap-1.5 text-muted-foreground"
                    >
                        <Cpu class="size-8 opacity-60" />
                        <span class="text-xs">No package photo available</span>
                    </div>
                </div>
            </div>

            <div class="rounded-xl border border-border bg-ink p-6 text-white">
                <p
                    class="text-[11px] font-semibold tracking-[0.18em] text-brand uppercase"
                >
                    Direct Sourcing Desk
                </p>
                <h3 class="mt-3 text-xl font-semibold">
                    Need this part sourced?
                </h3>
                <p class="mt-2 text-sm leading-relaxed text-slate-300">
                    Submit your quantity and target delivery. We return screened
                    anonymous lots and verified drop-in alternates — typically
                    within one business day.
                </p>
                <Link
                    :href="rfqHref"
                    class="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-md bg-brand px-4 py-2.5 text-sm font-semibold text-brand-foreground hover:brightness-95"
                >
                    Submit RFQ for {{ props.part.part_number }}
                    <ArrowUpRight class="size-4" />
                </Link>
                <div
                    class="mt-5 space-y-2 border-t border-slate-700 pt-4 text-xs text-slate-300"
                >
                    <p class="flex items-center gap-2">
                        <ShieldCheck class="size-4 text-brand" /> COC &amp;
                        date-code traceability
                    </p>
                    <p class="flex items-center gap-2">
                        <CalendarClock class="size-4 text-brand" /> Urgent &amp;
                        production-stop handling
                    </p>
                </div>
            </div>

            <div class="rounded-xl border border-border bg-card p-5">
                <h3 class="text-sm font-semibold text-foreground">
                    Network sourcing assurance
                </h3>
                <p class="mt-2 text-xs leading-relaxed text-muted-foreground">
                    Chipaxia sources components through OEM excess, factory
                    surplus, and authorized channels. Network availability is
                    subject to supplier confirmation, with sourcing handled
                    confidentially.
                </p>
                <Link
                    href="/model"
                    class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-foreground hover:text-brand"
                >
                    Read our sourcing model <ArrowUpRight class="size-3.5" />
                </Link>
            </div>
        </aside>
    </div>
</template>
