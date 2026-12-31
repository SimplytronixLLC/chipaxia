<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Bookmark,
    Filter,
    GitCompareArrows,
    PackageSearch,
    RotateCcw,
    Search,
    ShieldCheck,
} from '@lucide/vue';
import { computed, reactive } from 'vue';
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
    verified_offer_count: number;
    total_stock: number;
    planning_quantity?: number | null;
    best_price: string | null;
    replacement_count: number;
    top_replacement: string | null;
    is_saved: boolean;
};

const props = defineProps<{
    parts: {
        data: PartItem[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    stats: { tracked: number; with_lots: number; with_replacements: number };
    categories: string[];
    statuses: string[];
    filters: {
        q: string;
        status: string;
        category: string;
        in_stock: boolean;
        has_replacement: boolean;
        sort: string;
    };
}>();

const user = computed(() => usePage().props.auth.user);

const form = reactive({
    q: props.filters.q,
    status: props.filters.status,
    category: props.filters.category,
    in_stock: props.filters.in_stock,
    has_replacement: props.filters.has_replacement,
    sort: props.filters.sort,
});

const apply = () => {
    router.get(
        '/catalog',
        {
            ...form,
            in_stock: form.in_stock ? 1 : undefined,
            has_replacement: form.has_replacement ? 1 : undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
};

const reset = () => {
    Object.assign(form, {
        q: '',
        status: '',
        category: '',
        in_stock: false,
        has_replacement: false,
        sort: 'lifecycle',
    });
    apply();
};

const activeFilterCount = computed(
    () =>
        [
            form.q,
            form.status,
            form.category,
            form.in_stock,
            form.has_replacement,
        ].filter(Boolean).length,
);

const watch = (part: PartItem) => {
    router.post(`/catalog/${part.id}/watch`, {}, { preserveScroll: true });
};
</script>

<template>
    <Head title="Sourcing Catalog — Chipaxia" />

    <div class="border-b border-border bg-panel/60">
        <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
            <p
                class="text-xs font-semibold tracking-[0.18em] text-brand uppercase"
            >
                Verified EOL &amp; Obsolete Supply
            </p>
            <h1
                class="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl"
            >
                Sourcing Catalog
            </h1>
            <p
                class="mt-3 max-w-3xl text-sm leading-relaxed text-muted-foreground sm:text-base"
            >
                Search by manufacturer part number, lifecycle status, or
                category. Lots are listed under anonymized supplier codes, each
                showing its own verification status.
            </p>
            <div
                class="mt-6 flex flex-wrap gap-6 text-xs text-muted-foreground"
            >
                <span class="flex items-center gap-1.5"
                    ><ShieldCheck class="size-4 text-brand" />
                    {{ formatNumber(props.stats.tracked) }} tracked parts</span
                >
                <span class="flex items-center gap-1.5"
                    ><PackageSearch class="size-4 text-brand" />
                    {{ formatNumber(props.stats.with_lots) }} with listed
                    lots</span
                >
                <span class="flex items-center gap-1.5"
                    ><GitCompareArrows class="size-4 text-brand" />
                    {{ formatNumber(props.stats.with_replacements) }} with
                    drop-in options</span
                >
            </div>
        </div>
    </div>

    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
        <!-- Filters -->
        <form
            class="rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5"
            @submit.prevent="apply"
        >
            <div
                class="flex items-center gap-2 text-xs font-semibold tracking-[0.14em] text-muted-foreground uppercase"
            >
                <Filter class="size-3.5 text-brand" />
                Filter requirements
                <span
                    v-if="activeFilterCount"
                    class="rounded bg-brand/15 px-1.5 py-0.5 text-brand"
                >
                    {{ activeFilterCount }} active
                </span>
            </div>

            <div class="mt-4 grid gap-3 md:grid-cols-12">
                <div class="relative md:col-span-4">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="form.q"
                        type="text"
                        placeholder="Part number, manufacturer, or description…"
                        class="w-full rounded-md border border-input bg-background py-2.5 pr-3 pl-9 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                    />
                </div>
                <select
                    v-model="form.status"
                    class="rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none md:col-span-2"
                >
                    <option value="">All lifecycles</option>
                    <option
                        v-for="status in props.statuses"
                        :key="status"
                        :value="status"
                    >
                        {{ status.replaceAll('_', ' ').toUpperCase() }}
                    </option>
                </select>
                <select
                    v-model="form.category"
                    class="rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none md:col-span-3"
                >
                    <option value="">All categories</option>
                    <option
                        v-for="category in props.categories"
                        :key="category"
                        :value="category"
                    >
                        {{ category }}
                    </option>
                </select>
                <select
                    v-model="form.sort"
                    class="rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none md:col-span-3"
                >
                    <option value="lifecycle">Sort: Obsolescence risk</option>
                    <option value="stock">Sort: Available stock</option>
                    <option value="price">Sort: Lowest indicative price</option>
                    <option value="part_number">Sort: Part number</option>
                </select>
            </div>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-4">
                <div class="flex flex-wrap gap-5 text-sm">
                    <label
                        class="inline-flex cursor-pointer items-center gap-2"
                    >
                        <input
                            v-model="form.in_stock"
                            type="checkbox"
                            class="size-4 accent-amber-500"
                        />
                        <span>Listed stock available</span>
                    </label>
                    <label
                        class="inline-flex cursor-pointer items-center gap-2"
                    >
                        <input
                            v-model="form.has_replacement"
                            type="checkbox"
                            class="size-4 accent-amber-500"
                        />
                        <span>Has drop-in replacement</span>
                    </label>
                </div>
                <div class="flex gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-md border border-border px-3.5 py-2 text-xs font-medium text-muted-foreground hover:text-foreground"
                        @click="reset"
                    >
                        <RotateCcw class="size-3.5" />
                        Reset
                    </button>
                    <button
                        type="submit"
                        class="rounded-md bg-ink px-4 py-2 text-xs font-semibold text-white hover:opacity-90"
                    >
                        Apply filters
                    </button>
                </div>
            </div>
        </form>

        <!-- Results -->
        <div class="mt-6 flex items-center justify-between">
            <p class="text-sm text-muted-foreground">
                <strong class="font-semibold text-foreground">{{
                    formatNumber(props.parts.total)
                }}</strong>
                {{ props.parts.total === 1 ? 'part' : 'parts' }} matched
            </p>
            <Link
                href="/rfq"
                class="text-xs font-semibold text-foreground hover:text-brand"
            >
                Can't find your MPN? Submit an RFQ →
            </Link>
        </div>

        <div
            class="mt-4 overflow-hidden rounded-xl border border-border bg-card shadow-sm"
        >
            <div v-if="props.parts.data.length === 0" class="p-12 text-center">
                <PackageSearch
                    class="mx-auto size-10 text-muted-foreground/50"
                />
                <h3 class="mt-4 text-base font-semibold">
                    No parts match those filters
                </h3>
                <p class="mt-1 text-sm text-muted-foreground">
                    Our brokerage desk sources on demand — submit your
                    requirement and we will find verified supply.
                </p>
                <Link
                    href="/rfq"
                    class="mt-5 inline-flex items-center gap-2 rounded-md bg-brand px-4 py-2 text-sm font-semibold text-brand-foreground"
                >
                    Submit a sourcing request
                    <ArrowRight class="size-4" />
                </Link>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[980px] text-left text-sm">
                    <thead
                        class="border-b border-border bg-muted/60 text-[11px] font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-5 py-3.5">Part Number</th>
                            <th class="px-4 py-3.5">Manufacturer / Category</th>
                            <th class="px-4 py-3.5">Lifecycle</th>
                            <th class="px-4 py-3.5 text-right">
                                Verified Lots
                            </th>
                            <th class="px-4 py-3.5 text-right">
                                Network Availability<span
                                    class="block text-xs font-normal text-muted-foreground normal-case"
                                    >Subject to confirmation</span
                                >
                            </th>
                            <th class="px-4 py-3.5 text-right">From</th>
                            <th class="px-4 py-3.5">Drop-In</th>
                            <th class="px-5 py-3.5 text-right">Inspect</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="part in props.parts.data"
                            :key="part.id"
                            class="transition hover:bg-muted/40"
                        >
                            <td class="px-5 py-4">
                                <Link
                                    :href="`/catalog/${part.id}`"
                                    class="font-mono font-semibold text-foreground hover:text-brand"
                                >
                                    {{ part.part_number }}
                                </Link>
                                <p
                                    class="mt-0.5 max-w-[270px] truncate text-xs text-muted-foreground"
                                >
                                    {{ part.description }}
                                </p>
                            </td>
                            <td class="px-4 py-4">
                                <p class="text-xs font-medium text-foreground">
                                    {{ part.manufacturer }}
                                </p>
                                <p
                                    class="mt-0.5 text-[11px] text-muted-foreground"
                                >
                                    {{ part.category }}
                                </p>
                            </td>
                            <td class="px-4 py-4">
                                <StatusPill
                                    kind="lifecycle"
                                    :value="part.lifecycle_status"
                                />
                                <p
                                    v-if="part.eol_date"
                                    class="mt-1 text-[10px] text-muted-foreground"
                                >
                                    EOL {{ part.eol_date }}
                                </p>
                            </td>
                            <td class="px-4 py-4 text-right tabular-nums">
                                <span class="font-medium">{{
                                    part.verified_offer_count
                                }}</span>
                                <span
                                    v-if="
                                        part.offer_count >
                                        part.verified_offer_count
                                    "
                                    class="text-xs text-muted-foreground"
                                >
                                    / {{ part.offer_count }}
                                </span>
                            </td>
                            <td
                                class="px-4 py-4 text-right font-medium tabular-nums"
                            >
                                {{
                                    part.total_stock || part.planning_quantity
                                        ? String(
                                              part.total_stock ||
                                                  part.planning_quantity ||
                                                  0,
                                          ) + ' Pcs'
                                        : 'Quantity on request'
                                }}
                            </td>
                            <td
                                class="px-4 py-4 text-right font-semibold tabular-nums"
                            >
                                {{ formatMoney(part.best_price) }}
                            </td>
                            <td class="px-4 py-4">
                                <Link
                                    v-if="part.top_replacement"
                                    :href="`/catalog/${part.id}#replacements`"
                                    class="inline-flex items-center gap-1 font-mono text-xs font-medium text-emerald-700 hover:underline dark:text-emerald-300"
                                >
                                    <GitCompareArrows class="size-3.5" />
                                    {{ part.top_replacement }}
                                </Link>
                                <span
                                    v-else
                                    class="text-xs text-muted-foreground"
                                    >—</span
                                >
                            </td>
                            <td class="px-5 py-4 text-right">
                                <div class="inline-flex items-center gap-2">
                                    <button
                                        v-if="user"
                                        type="button"
                                        :title="
                                            part.is_saved
                                                ? 'Remove from watchlist'
                                                : 'Add to watchlist'
                                        "
                                        class="rounded p-1.5 transition hover:bg-muted"
                                        :class="
                                            part.is_saved
                                                ? 'text-brand'
                                                : 'text-muted-foreground'
                                        "
                                        @click="watch(part)"
                                    >
                                        <Bookmark
                                            class="size-4"
                                            :fill="
                                                part.is_saved
                                                    ? 'currentColor'
                                                    : 'none'
                                            "
                                        />
                                    </button>
                                    <Link
                                        :href="`/catalog/${part.id}`"
                                        class="text-xs font-semibold text-foreground hover:text-brand"
                                    >
                                        View →
                                    </Link>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <nav
            v-if="props.parts.last_page > 1"
            class="mt-4 flex items-center justify-between text-sm"
        >
            <Link
                v-if="props.parts.prev_page_url"
                :href="props.parts.prev_page_url"
                class="rounded-md border border-border px-3.5 py-2 font-medium hover:bg-muted"
            >
                ← Previous
            </Link>
            <span v-else />
            <span class="text-muted-foreground"
                >Page {{ props.parts.current_page }} of
                {{ formatNumber(props.parts.last_page) }}</span
            >
            <Link
                v-if="props.parts.next_page_url"
                :href="props.parts.next_page_url"
                class="rounded-md border border-border px-3.5 py-2 font-medium hover:bg-muted"
            >
                Next →
            </Link>
            <span v-else />
        </nav>
    </div>
</template>
