<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    BadgeCheck,
    CheckCircle2,
    Clock3,
    GitCompareArrows,
    LockKeyhole,
    ShieldCheck,
} from '@lucide/vue';
import { computed } from 'vue';
import StatusPill from '@/components/StatusPill.vue';
import { lifecycleNeedLabels, urgencyLabels } from '@/lib/labels';

type PartItem = {
    id: number;
    part_number: string;
    manufacturer: string;
    description: string;
    lifecycle_status: string;
    total_stock: number;
    best_price: string | null;
};

const props = defineProps<{
    prefill: {
        part_number: string;
        manufacturer: string;
        quantity: string | number | null;
        notes: string;
    };
    matched_part: PartItem | null;
    lifecycle_needs: string[];
    urgencies: string[];
}>();

const user = computed(() => usePage().props.auth.user);

const form = useForm({
    contact_name: user.value?.name ?? '',
    contact_email: user.value?.email ?? '',
    company: user.value?.company ?? '',
    part_number: props.prefill.part_number ?? '',
    manufacturer: props.prefill.manufacturer ?? '',
    quantity: props.prefill.quantity ? String(props.prefill.quantity) : '',
    target_price: '',
    needed_by: '',
    urgency: 'standard',
    lifecycle_need: 'eol',
    notes: props.prefill.notes,
});

const submit = () => {
    form.post('/rfq');
};
</script>

<template>
    <Head title="Submit a Sourcing Request — Chipaxia" />

    <div class="border-b border-border bg-panel/60">
        <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
            <p
                class="text-xs font-semibold tracking-[0.18em] text-brand uppercase"
            >
                Confidential RFQ Intake
            </p>
            <h1
                class="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl"
            >
                Submit a sourcing request
            </h1>
            <p
                class="mt-3 max-w-3xl text-sm leading-relaxed text-muted-foreground sm:text-base"
            >
                Tell us what you need. We match your requirement against
                screened OEM excess, factory surplus, authorized channels, and
                verified drop-in replacements — with supplier identities
                withheld until you are ready.
            </p>
        </div>
    </div>

    <div
        class="mx-auto grid max-w-7xl gap-8 px-4 py-10 sm:px-6 lg:grid-cols-12"
    >
        <form
            class="rounded-xl border border-border bg-card p-6 shadow-sm sm:p-8 lg:col-span-8"
            @submit.prevent="submit"
        >
            <div class="flex items-center gap-2 border-b border-border pb-4">
                <span
                    class="flex size-7 items-center justify-center rounded bg-ink text-xs font-bold text-brand"
                    >1</span
                >
                <h2 class="text-base font-semibold">Your organization</h2>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <label
                        for="contact_name"
                        class="block text-xs font-semibold text-foreground"
                        >Contact name
                        <span class="text-rose-500">*</span></label
                    >
                    <input
                        id="contact_name"
                        v-model="form.contact_name"
                        type="text"
                        required
                        autocomplete="name"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="Elena Vasquez"
                    />
                    <p
                        v-if="form.errors.contact_name"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.contact_name }}
                    </p>
                </div>
                <div>
                    <label
                        for="contact_email"
                        class="block text-xs font-semibold text-foreground"
                        >Work email <span class="text-rose-500">*</span></label
                    >
                    <input
                        id="contact_email"
                        v-model="form.contact_email"
                        type="email"
                        required
                        autocomplete="email"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="name@company.com"
                    />
                    <p
                        v-if="form.errors.contact_email"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.contact_email }}
                    </p>
                </div>
                <div class="sm:col-span-2">
                    <label
                        for="company"
                        class="block text-xs font-semibold text-foreground"
                        >Company <span class="text-rose-500">*</span></label
                    >
                    <input
                        id="company"
                        v-model="form.company"
                        type="text"
                        required
                        autocomplete="organization"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="Apex Industrial Automation"
                    />
                    <p
                        v-if="form.errors.company"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.company }}
                    </p>
                </div>
            </div>

            <div
                class="mt-8 flex items-center gap-2 border-b border-border pb-4"
            >
                <span
                    class="flex size-7 items-center justify-center rounded bg-ink text-xs font-bold text-brand"
                    >2</span
                >
                <h2 class="text-base font-semibold">Component requirement</h2>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <label
                        for="part_number"
                        class="block text-xs font-semibold text-foreground"
                        >Manufacturer part number
                        <span class="text-rose-500">*</span></label
                    >
                    <input
                        id="part_number"
                        v-model="form.part_number"
                        type="text"
                        required
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 font-mono text-sm uppercase focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="LM2576T-5.0"
                    />
                    <p
                        v-if="form.errors.part_number"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.part_number }}
                    </p>
                </div>
                <div>
                    <label
                        for="manufacturer"
                        class="block text-xs font-semibold text-foreground"
                        >Manufacturer</label
                    >
                    <input
                        id="manufacturer"
                        v-model="form.manufacturer"
                        type="text"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="Texas Instruments"
                    />
                    <p
                        v-if="form.errors.manufacturer"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.manufacturer }}
                    </p>
                </div>
                <div>
                    <label
                        for="quantity"
                        class="block text-xs font-semibold text-foreground"
                        >Required quantity
                        <span class="text-rose-500">*</span></label
                    >
                    <input
                        id="quantity"
                        v-model="form.quantity"
                        type="number"
                        min="1"
                        required
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm tabular-nums focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="1000"
                    />
                    <p
                        v-if="form.errors.quantity"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.quantity }}
                    </p>
                </div>
                <div>
                    <label
                        for="target_price"
                        class="block text-xs font-semibold text-foreground"
                        >Target unit price (USD)</label
                    >
                    <input
                        id="target_price"
                        v-model="form.target_price"
                        type="number"
                        min="0"
                        step="0.01"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm tabular-nums focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="2.40"
                    />
                    <p
                        v-if="form.errors.target_price"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.target_price }}
                    </p>
                </div>
                <div>
                    <label
                        for="needed_by"
                        class="block text-xs font-semibold text-foreground"
                        >Needed by</label
                    >
                    <input
                        id="needed_by"
                        v-model="form.needed_by"
                        type="date"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                    />
                    <p
                        v-if="form.errors.needed_by"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.needed_by }}
                    </p>
                </div>
                <div>
                    <label
                        for="urgency"
                        class="block text-xs font-semibold text-foreground"
                        >Urgency <span class="text-rose-500">*</span></label
                    >
                    <select
                        id="urgency"
                        v-model="form.urgency"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                    >
                        <option
                            v-for="urgency in props.urgencies"
                            :key="urgency"
                            :value="urgency"
                        >
                            {{ urgencyLabels[urgency] }}
                        </option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label
                        for="lifecycle_need"
                        class="block text-xs font-semibold text-foreground"
                        >Sourcing scenario
                        <span class="text-rose-500">*</span></label
                    >
                    <select
                        id="lifecycle_need"
                        v-model="form.lifecycle_need"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                    >
                        <option
                            v-for="need in props.lifecycle_needs"
                            :key="need"
                            :value="need"
                        >
                            {{ lifecycleNeedLabels[need] }}
                        </option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label
                        for="notes"
                        class="block text-xs font-semibold text-foreground"
                        >Technical notes &amp; documentation requirements</label
                    >
                    <textarea
                        id="notes"
                        v-model="form.notes"
                        rows="4"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="Date-code restrictions, COC / X-Ray / decap requirements, acceptable drop-in alternates, target package…"
                    />
                    <p
                        v-if="form.errors.notes"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.notes }}
                    </p>
                </div>
            </div>

            <div
                class="mt-8 flex flex-wrap items-center justify-between gap-4 border-t border-border pt-6"
            >
                <p
                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                >
                    <LockKeyhole class="size-4 text-brand" />
                    Confidential · Supplier identities released only under NDA
                </p>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="inline-flex items-center gap-2 rounded-md bg-brand px-6 py-3 text-sm font-semibold text-brand-foreground shadow-sm transition hover:brightness-95 disabled:opacity-60"
                >
                    {{
                        form.processing
                            ? 'Submitting…'
                            : 'Submit sourcing request'
                    }}
                    <ArrowRight class="size-4" />
                </button>
            </div>
        </form>

        <aside class="space-y-5 lg:col-span-4">
            <div
                v-if="props.matched_part"
                class="rounded-xl border border-brand/40 bg-brand/8 p-6"
            >
                <p
                    class="flex items-center gap-1.5 text-[11px] font-semibold tracking-[0.16em] text-foreground uppercase"
                >
                    <CheckCircle2 class="size-4 text-brand" />
                    Matched in catalog
                </p>
                <h3
                    class="mt-3 font-mono text-lg font-semibold text-foreground"
                >
                    {{ props.matched_part.part_number }}
                </h3>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{ props.matched_part.manufacturer }}
                </p>
                <div class="mt-4 flex items-center gap-2">
                    <StatusPill
                        kind="lifecycle"
                        :value="props.matched_part.lifecycle_status"
                    />
                </div>
                <p class="mt-4 text-sm text-muted-foreground">
                    {{ props.matched_part.description }}
                </p>
                <div
                    class="mt-4 flex justify-between border-t border-brand/25 pt-4 text-xs"
                >
                    <span class="text-muted-foreground"
                        >Standing listed stock</span
                    >
                    <span class="font-semibold text-foreground tabular-nums"
                        >{{ props.matched_part.total_stock }} pcs</span
                    >
                </div>
                <Link
                    :href="`/catalog/${props.matched_part.id}`"
                    class="mt-4 inline-flex items-center gap-1 text-xs font-semibold text-foreground hover:text-brand"
                >
                    <GitCompareArrows class="size-3.5" />
                    Inspect lots &amp; drop-ins
                </Link>
            </div>

            <div class="rounded-xl border border-border bg-ink p-6 text-white">
                <p
                    class="text-[11px] font-semibold tracking-[0.18em] text-brand uppercase"
                >
                    What happens next
                </p>
                <ul class="mt-4 space-y-4 text-sm text-slate-300">
                    <li class="flex gap-3">
                        <BadgeCheck class="mt-0.5 size-4 shrink-0 text-brand" />
                        <span
                            >Your requirement receives a unique reference and is
                            routed to our engineering desk.</span
                        >
                    </li>
                    <li class="flex gap-3">
                        <CheckCircle2
                            class="mt-0.5 size-4 shrink-0 text-brand"
                        />
                        <span
                            >We check EOL / PCN history and verified drop-in
                            alternatives.</span
                        >
                    </li>
                    <li class="flex gap-3">
                        <Clock3 class="mt-0.5 size-4 shrink-0 text-brand" />
                        <span
                            >Anonymous supply responses typically arrive within
                            one business day.</span
                        >
                    </li>
                    <li class="flex gap-3">
                        <ShieldCheck
                            class="mt-0.5 size-4 shrink-0 text-brand"
                        />
                        <span
                            >All offers include date code, certifications, and
                            screening status.</span
                        >
                    </li>
                </ul>
            </div>
        </aside>
    </div>
</template>
