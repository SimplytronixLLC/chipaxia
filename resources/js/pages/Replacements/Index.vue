<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowRight,
    GitCompareArrows,
    RotateCcw,
    Search,
    ShieldCheck,
} from '@lucide/vue';
import { reactive } from 'vue';
import StatusPill from '@/components/StatusPill.vue';
import { formatMoney, formatNumber } from '@/lib/labels';

type ReplacementItem = {
    id: number;
    compatibility: string;
    confidence: string;
    summary: string;
    technical_notes: string | null;
    verified_by: string | null;
    verified_at: string | null;
    original_part: {
        id: number;
        part_number: string;
        manufacturer: string;
        lifecycle_status: string;
        package_type: string | null;
        available_stock: number;
    } | null;
    replacement_part: {
        id: number;
        part_number: string;
        manufacturer: string;
        lifecycle_status: string;
        package_type: string | null;
        typical_price: string | null;
        available_stock: number;
    } | null;
};

const props = defineProps<{
    replacements: ReplacementItem[];
    filters: { q: string; compatibility: string; confidence: string };
    summary: { total: number; verified: number; form_fit_function: number };
}>();

const form = reactive({
    q: props.filters.q,
    compatibility: props.filters.compatibility,
    confidence: props.filters.confidence,
});

const apply = () =>
    router.get('/replacements', form, {
        preserveState: true,
        preserveScroll: true,
    });

const reset = () => {
    Object.assign(form, { q: '', compatibility: '', confidence: '' });
    apply();
};
</script>

<template>
    <Head title="Drop-In Replacement Finder — Chipaxia" />

    <div class="border-b border-border bg-panel/60">
        <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
            <p
                class="text-xs font-semibold tracking-[0.18em] text-brand uppercase"
            >
                Engineering Cross-References
            </p>
            <h1
                class="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl"
            >
                Drop-In Replacement Finder
            </h1>
            <p
                class="mt-3 max-w-3xl text-sm leading-relaxed text-muted-foreground sm:text-base"
            >
                Alternatives for EOL, obsolete, and NRND semiconductors. Each
                pairing documents fit level, verification status, and the
                electrical or layout deltas your engineering team needs to
                review.
            </p>
            <div
                class="mt-6 flex flex-wrap gap-6 text-xs text-muted-foreground"
            >
                <span class="flex items-center gap-1.5"
                    ><GitCompareArrows class="size-4 text-brand" />
                    {{ props.summary.total }} cross-references</span
                >
                <span class="flex items-center gap-1.5"
                    ><ShieldCheck class="size-4 text-brand" />
                    {{ props.summary.verified }} engineering-verified</span
                >
                <span class="flex items-center gap-1.5"
                    ><ShieldCheck class="size-4 text-brand" />
                    {{ props.summary.form_fit_function }}
                    form-fit-function</span
                >
            </div>
        </div>
    </div>

    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
        <form
            class="rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5"
            @submit.prevent="apply"
        >
            <div class="grid gap-3 md:grid-cols-12">
                <div class="relative md:col-span-6">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <input
                        v-model="form.q"
                        type="text"
                        placeholder="Search original or replacement MPN / manufacturer…"
                        class="w-full rounded-md border border-input bg-background py-2.5 pr-3 pl-9 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                    />
                </div>
                <select
                    v-model="form.compatibility"
                    class="rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none md:col-span-3"
                >
                    <option value="">All fit levels</option>
                    <option value="form_fit_function">Form-Fit-Function</option>
                    <option value="pin_compatible">Pin-Compatible</option>
                    <option value="functional_equivalent">
                        Functional Equivalent
                    </option>
                </select>
                <select
                    v-model="form.confidence"
                    class="rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none md:col-span-3"
                >
                    <option value="">All verification levels</option>
                    <option value="verified">Verified Drop-In</option>
                    <option value="engineering_review">
                        Engineering Review
                    </option>
                    <option value="candidate">Candidate</option>
                </select>
            </div>
            <div class="mt-4 flex justify-end gap-2">
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-md border border-border px-3.5 py-2 text-xs font-medium text-muted-foreground hover:text-foreground"
                    @click="reset"
                >
                    <RotateCcw class="size-3.5" /> Reset
                </button>
                <button
                    type="submit"
                    class="rounded-md bg-ink px-4 py-2 text-xs font-semibold text-white hover:opacity-90"
                >
                    Search cross-references
                </button>
            </div>
        </form>

        <div class="mt-6 space-y-4">
            <div
                v-for="item in props.replacements"
                :key="item.id"
                class="rounded-xl border border-border bg-card p-5 transition hover:border-brand/40"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <StatusPill
                            kind="confidence"
                            :value="item.confidence"
                        />
                        <StatusPill
                            :label="item.compatibility.replaceAll('_', ' ')"
                            tone="neutral"
                        />
                        <span
                            v-if="item.verified_at"
                            class="text-[11px] text-muted-foreground"
                        >
                            Verified {{ item.verified_at }} ·
                            {{ item.verified_by }}
                        </span>
                    </div>
                    <span class="text-xs text-muted-foreground">
                        {{
                            item.replacement_part
                                ? `${formatNumber(item.replacement_part.available_stock)} pcs available`
                                : ''
                        }}
                    </span>
                </div>

                <div
                    class="mt-4 grid items-center gap-4 rounded-lg border border-border/70 bg-panel/50 p-4 md:grid-cols-11"
                >
                    <div class="md:col-span-5">
                        <p
                            class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            Obsolete / EOL Original
                        </p>
                        <Link
                            v-if="item.original_part"
                            :href="`/catalog/${item.original_part.id}`"
                            class="mt-1 inline-block font-mono text-base font-semibold text-foreground hover:text-brand"
                        >
                            {{ item.original_part.part_number }}
                        </Link>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ item.original_part?.manufacturer }} ·
                            {{ item.original_part?.package_type }}
                        </p>
                        <div class="mt-2">
                            <StatusPill
                                v-if="item.original_part"
                                kind="lifecycle"
                                :value="item.original_part.lifecycle_status"
                            />
                        </div>
                    </div>

                    <div class="flex items-center justify-center md:col-span-1">
                        <span
                            class="flex size-9 items-center justify-center rounded-full bg-brand/15 text-brand"
                        >
                            <ArrowRight class="size-4 rotate-90 md:rotate-0" />
                        </span>
                    </div>

                    <div class="md:col-span-5">
                        <p
                            class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            Recommended Replacement
                        </p>
                        <Link
                            v-if="item.replacement_part"
                            :href="`/catalog/${item.replacement_part.id}`"
                            class="mt-1 inline-block font-mono text-base font-semibold text-emerald-700 hover:underline dark:text-emerald-300"
                        >
                            {{ item.replacement_part.part_number }}
                        </Link>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ item.replacement_part?.manufacturer }} ·
                            {{ item.replacement_part?.package_type }}
                        </p>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <StatusPill
                                v-if="item.replacement_part"
                                kind="lifecycle"
                                :value="item.replacement_part.lifecycle_status"
                            />
                            <span
                                class="text-xs font-medium text-muted-foreground tabular-nums"
                            >
                                {{
                                    formatMoney(
                                        item.replacement_part?.typical_price,
                                    )
                                }}
                                typ.
                            </span>
                        </div>
                    </div>
                </div>

                <p class="mt-4 text-sm font-medium text-foreground">
                    {{ item.summary }}
                </p>
                <p
                    v-if="item.technical_notes"
                    class="mt-1.5 text-sm leading-relaxed text-muted-foreground"
                >
                    {{ item.technical_notes }}
                </p>
                <div
                    class="mt-4 flex flex-wrap gap-3 border-t border-border pt-3 text-xs"
                >
                    <Link
                        v-if="item.original_part"
                        :href="`/rfq?part=${encodeURIComponent(item.original_part.part_number)}`"
                        class="font-semibold text-foreground hover:text-brand"
                    >
                        Request original supply →
                    </Link>
                    <Link
                        v-if="item.replacement_part"
                        :href="`/rfq?part=${encodeURIComponent(item.replacement_part.part_number)}`"
                        class="font-semibold text-foreground hover:text-brand"
                    >
                        Request replacement quote →
                    </Link>
                </div>
            </div>

            <div
                v-if="props.replacements.length === 0"
                class="rounded-xl border border-dashed border-border p-12 text-center"
            >
                <GitCompareArrows
                    class="mx-auto size-10 text-muted-foreground/50"
                />
                <h3 class="mt-4 text-base font-semibold">
                    No published cross-reference for that query
                </h3>
                <p class="mt-1 text-sm text-muted-foreground">
                    Submit an RFQ and our engineering desk will evaluate a
                    pin-to-pin or form-fit-function alternate for your board.
                </p>
                <Link
                    href="/rfq"
                    class="mt-5 inline-block rounded-md bg-brand px-4 py-2 text-sm font-semibold text-brand-foreground"
                >
                    Request a cross-reference
                </Link>
            </div>
        </div>
    </div>
</template>
