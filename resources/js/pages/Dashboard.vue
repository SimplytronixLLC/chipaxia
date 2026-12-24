<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    Bookmark,
    Boxes,
    CheckCircle2,
    ClipboardList,
    FileCheck2,
    GitCompareArrows,
    Plus,
    Quote,
} from '@lucide/vue';
import { computed } from 'vue';
import StatusPill from '@/components/StatusPill.vue';
import { formatDate, formatMoney, formatNumber } from '@/lib/labels';
import { dashboard } from '@/routes';

type RequestItem = {
    id: number;
    reference: string;
    part_number: string;
    manufacturer: string | null;
    quantity: number;
    status: string;
    urgency: string;
    created_at: string | null;
    quote_count: number;
    best_quote_price: string | null;
};

type SavedPartItem = {
    id: number;
    part_number: string;
    manufacturer: string;
    lifecycle_status: string;
    total_stock: number;
    best_price: string | null;
    top_replacement: string | null;
    is_saved: boolean;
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
    part: { part_number: string; manufacturer: string } | null;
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

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});

const props = defineProps<{
    stats: {
        open_requests: number;
        quotes_received: number;
        saved_parts: number;
        verified_lots: number;
    };
    requests: RequestItem[];
    saved_parts: SavedPartItem[];
    recent_lots: LotItem[];
    drop_in_alerts: ReplacementItem[];
    saved_ids: number[];
}>();

const firstName = computed(() => {
    const name = String(
        (usePage().props.auth.user as { name?: string } | null)?.name ?? '',
    );
    return name ? name.split(' ')[0] : 'there';
});

const toggleWatch = (partId: number) => {
    router.post(`/catalog/${partId}/watch`, {}, { preserveScroll: true });
};
</script>

<template>
    <Head title="Sourcing Workspace — Chipaxia" />

    <div class="flex flex-col gap-6 p-4 sm:p-6 lg:p-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-xs font-semibold tracking-[0.18em] text-brand uppercase"
                >
                    Buyer Workspace
                </p>
                <h1
                    class="mt-2 text-2xl font-semibold tracking-tight text-foreground sm:text-3xl"
                >
                    Welcome back, {{ firstName }}.
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Track active RFQs, anonymous supply responses, watched
                    parts, and verified drop-in alerts.
                </p>
            </div>
            <Link
                href="/rfq"
                class="inline-flex items-center gap-2 rounded-md bg-brand px-4 py-2.5 text-sm font-semibold text-brand-foreground hover:brightness-95"
            >
                <Plus class="size-4" />
                New sourcing request
            </Link>
        </div>

        <!-- Stats -->
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-border bg-card p-5">
                <div class="flex items-center justify-between">
                    <p
                        class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        Active Requests
                    </p>
                    <ClipboardList class="size-4 text-brand" />
                </div>
                <p class="mt-3 text-3xl font-semibold tabular-nums">
                    {{ props.stats.open_requests }}
                </p>
                <Link
                    href="/requests"
                    class="mt-2 inline-block text-xs font-medium text-muted-foreground hover:text-foreground"
                >
                    View all requests →
                </Link>
            </div>
            <div class="rounded-xl border border-border bg-card p-5">
                <div class="flex items-center justify-between">
                    <p
                        class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        Anonymous Quotes
                    </p>
                    <Quote class="size-4 text-brand" />
                </div>
                <p class="mt-3 text-3xl font-semibold tabular-nums">
                    {{ props.stats.quotes_received }}
                </p>
                <p class="mt-2 text-xs text-muted-foreground">
                    Across all your requirements
                </p>
            </div>
            <div class="rounded-xl border border-border bg-card p-5">
                <div class="flex items-center justify-between">
                    <p
                        class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        Watched Parts
                    </p>
                    <Bookmark class="size-4 text-brand" />
                </div>
                <p class="mt-3 text-3xl font-semibold tabular-nums">
                    {{ props.stats.saved_parts }}
                </p>
                <Link
                    href="/catalog"
                    class="mt-2 inline-block text-xs font-medium text-muted-foreground hover:text-foreground"
                >
                    Explore catalog →
                </Link>
            </div>
            <div class="rounded-xl border border-border bg-card p-5">
                <div class="flex items-center justify-between">
                    <p
                        class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        Verified Lots
                    </p>
                    <Boxes class="size-4 text-brand" />
                </div>
                <p class="mt-3 text-3xl font-semibold tabular-nums">
                    {{ props.stats.verified_lots }}
                </p>
                <Link
                    href="/surplus"
                    class="mt-2 inline-block text-xs font-medium text-muted-foreground hover:text-foreground"
                >
                    Browse anonymous surplus →
                </Link>
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-12">
            <!-- Active RFQs -->
            <section
                class="rounded-xl border border-border bg-card xl:col-span-7"
            >
                <div
                    class="flex items-center justify-between border-b border-border px-5 py-4"
                >
                    <h2 class="text-sm font-semibold text-foreground">
                        Recent Sourcing Requests
                    </h2>
                    <Link
                        href="/requests"
                        class="text-xs font-semibold text-foreground hover:text-brand"
                    >
                        View all <ArrowUpRight class="inline size-3.5" />
                    </Link>
                </div>
                <div
                    v-if="props.requests.length"
                    class="divide-y divide-border"
                >
                    <Link
                        v-for="req in props.requests"
                        :key="req.id"
                        :href="`/requests/${req.id}`"
                        class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 transition hover:bg-muted/40"
                    >
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="font-mono text-sm font-semibold text-foreground"
                                    >{{ req.part_number }}</span
                                >
                                <StatusPill
                                    kind="request_status"
                                    :value="req.status"
                                />
                            </div>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ req.reference }} ·
                                {{ formatNumber(req.quantity) }} pcs ·
                                {{ formatDate(req.created_at) }}
                            </p>
                        </div>
                        <div class="text-right">
                            <p class="text-xs font-semibold text-foreground">
                                {{ req.quote_count }}
                                {{ req.quote_count === 1 ? 'quote' : 'quotes' }}
                            </p>
                            <p
                                v-if="req.best_quote_price"
                                class="text-xs text-brand tabular-nums"
                            >
                                from {{ formatMoney(req.best_quote_price) }}
                            </p>
                        </div>
                    </Link>
                </div>
                <div v-else class="p-10 text-center">
                    <ClipboardList
                        class="mx-auto size-9 text-muted-foreground/50"
                    />
                    <p class="mt-3 text-sm font-medium">
                        No sourcing requests yet
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Submit your first requirement to activate our supply
                        network.
                    </p>
                    <Link
                        href="/rfq"
                        class="mt-4 inline-block rounded-md bg-brand px-4 py-2 text-xs font-semibold text-brand-foreground"
                    >
                        Submit RFQ
                    </Link>
                </div>
            </section>

            <!-- Watchlist -->
            <section
                class="rounded-xl border border-border bg-card xl:col-span-5"
            >
                <div
                    class="flex items-center justify-between border-b border-border px-5 py-4"
                >
                    <h2 class="text-sm font-semibold text-foreground">
                        Watchlist
                    </h2>
                    <Link
                        href="/catalog"
                        class="text-xs font-semibold text-foreground hover:text-brand"
                    >
                        Add parts <ArrowUpRight class="inline size-3.5" />
                    </Link>
                </div>
                <div
                    v-if="props.saved_parts.length"
                    class="divide-y divide-border"
                >
                    <div
                        v-for="part in props.saved_parts"
                        :key="part.id"
                        class="flex items-center justify-between gap-3 px-5 py-3.5"
                    >
                        <div class="min-w-0">
                            <Link
                                :href="`/catalog/${part.id}`"
                                class="font-mono text-sm font-semibold text-foreground hover:text-brand"
                            >
                                {{ part.part_number }}
                            </Link>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ part.manufacturer }}
                            </p>
                            <div
                                class="mt-1.5 flex flex-wrap items-center gap-2"
                            >
                                <StatusPill
                                    kind="lifecycle"
                                    :value="part.lifecycle_status"
                                />
                                <span
                                    class="text-[11px] text-muted-foreground tabular-nums"
                                >
                                    {{ formatNumber(part.total_stock) }} pcs
                                </span>
                            </div>
                        </div>
                        <button
                            type="button"
                            title="Remove from watchlist"
                            class="rounded p-1.5 text-brand hover:bg-muted"
                            @click="toggleWatch(part.id)"
                        >
                            <Bookmark class="size-4 fill-current" />
                        </button>
                    </div>
                </div>
                <div v-else class="p-10 text-center">
                    <Bookmark class="mx-auto size-9 text-muted-foreground/50" />
                    <p class="mt-3 text-sm font-medium">
                        Your watchlist is empty
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Bookmark EOL parts to monitor lots and drop-ins.
                    </p>
                </div>
            </section>
        </div>

        <div class="grid gap-6 xl:grid-cols-2">
            <!-- Drop-in alerts -->
            <section class="rounded-xl border border-border bg-card">
                <div
                    class="flex items-center justify-between border-b border-border px-5 py-4"
                >
                    <h2 class="flex items-center gap-2 text-sm font-semibold">
                        <GitCompareArrows class="size-4 text-brand" />
                        Verified Drop-In Alerts
                    </h2>
                    <Link
                        href="/replacements"
                        class="text-xs font-semibold hover:text-brand"
                        >All cross-refs →</Link
                    >
                </div>
                <div class="divide-y divide-border">
                    <div
                        v-for="item in props.drop_in_alerts"
                        :key="item.id"
                        class="px-5 py-4"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="font-mono text-xs text-muted-foreground line-through"
                                >{{ item.original_part?.part_number }}</span
                            >
                            <span class="text-xs text-brand">→</span>
                            <Link
                                :href="`/catalog/${item.replacement_part?.id}`"
                                class="font-mono text-sm font-semibold text-foreground hover:text-brand"
                            >
                                {{ item.replacement_part?.part_number }}
                            </Link>
                            <StatusPill
                                kind="confidence"
                                :value="item.confidence"
                            />
                        </div>
                        <p
                            class="mt-1.5 text-xs leading-relaxed text-muted-foreground"
                        >
                            {{ item.summary }}
                        </p>
                    </div>
                    <div
                        v-if="!props.drop_in_alerts.length"
                        class="p-8 text-center text-sm text-muted-foreground"
                    >
                        No new drop-in alerts.
                    </div>
                </div>
            </section>

            <!-- Recent verified lots -->
            <section class="rounded-xl border border-border bg-card">
                <div
                    class="flex items-center justify-between border-b border-border px-5 py-4"
                >
                    <h2 class="flex items-center gap-2 text-sm font-semibold">
                        <CheckCircle2 class="size-4 text-brand" />
                        Recent Verified Lots
                    </h2>
                    <Link
                        href="/surplus"
                        class="text-xs font-semibold hover:text-brand"
                        >All lots →</Link
                    >
                </div>
                <div class="divide-y divide-border">
                    <Link
                        v-for="lot in props.recent_lots"
                        :key="lot.id"
                        :href="`/surplus/${lot.id}`"
                        class="flex items-center justify-between gap-4 px-5 py-3.5 transition hover:bg-muted/40"
                    >
                        <div class="min-w-0">
                            <p
                                class="font-mono text-sm font-semibold text-foreground"
                            >
                                {{ lot.part?.part_number }}
                            </p>
                            <p
                                class="mt-0.5 flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <FileCheck2 class="size-3.5 text-emerald-600" />
                                {{ lot.lot_code }} · {{ lot.supplier_code }} ·
                                DC {{ lot.date_code }}
                            </p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p
                                class="text-sm font-semibold text-brand tabular-nums"
                            >
                                {{ formatMoney(lot.unit_price) }}
                            </p>
                            <p
                                class="text-[11px] text-muted-foreground tabular-nums"
                            >
                                {{ formatNumber(lot.quantity) }} pcs
                            </p>
                        </div>
                    </Link>
                </div>
            </section>
        </div>
    </div>
</template>
