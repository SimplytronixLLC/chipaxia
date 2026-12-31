<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

type Requirement = {
    id: number;
    part_number: string;
    manufacturer: string;
    quantity: number;
};

defineProps<{
    approved: boolean;
    requirements: {
        data: Requirement[];
        next_page_url: string | null;
        prev_page_url: string | null;
    } | null;
    offers: {
        id: number;
        part_number: string;
        available_quantity: number;
        cost: string;
        status: string;
    }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Vendor Network',
        href: '/vendor',
    },
];

const selected = ref<number | null>(null);

const form = useForm({
    available_quantity: 1,
    cost: '',
    date_code: '',
    lead_time: '',
    part_condition: 'Original New',
    packaging: '',
});

const conditions = [
    'Original New',
    'NOS',
    'Original New - Open Packaging',
    'Refurbished',
    'Used/Pulled',
    'Other',
];

function openOffer(id: number) {
    selected.value = id;
    form.reset();
    form.clearErrors();
}

function submit(id: number) {
    form.post('/vendor/requirements/' + id + '/offer', {
        preserveScroll: true,
        onSuccess: () => {
            selected.value = null;
            form.reset();
        },
    });
}
</script>

<template>
    <Head title="Vendor Network" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Vendor Network
                    </h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Manage sourcing opportunities and submit quotations.
                    </p>
                </div>

                <Link
                    v-if="approved"
                    href="/my-stock"
                    class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground"
                >
                    Manage Inventory
                </Link>
            </div>

            <div
                v-if="!approved"
                class="rounded-xl border bg-card p-6 text-card-foreground"
            >
                Access requires an approved stockist or distributor account.
                Contact Chipaxia for account review.
            </div>

            <template v-else>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div
                        class="rounded-xl border bg-card p-5 text-card-foreground"
                    >
                        <p class="text-sm text-muted-foreground">
                            Open RFQs on this page
                        </p>
                        <p class="mt-2 text-3xl font-semibold">
                            {{ requirements?.data.length ?? 0 }}
                        </p>
                    </div>

                    <div
                        class="rounded-xl border bg-card p-5 text-card-foreground"
                    >
                        <p class="text-sm text-muted-foreground">
                            Offers displayed
                        </p>
                        <p class="mt-2 text-3xl font-semibold">
                            {{ offers.length }}
                        </p>
                    </div>

                    <Link
                        href="/vendor/orders"
                        class="rounded-xl border bg-card p-5 text-card-foreground transition hover:border-primary"
                    >
                        <p class="text-sm text-muted-foreground">
                            Purchase Orders
                        </p>
                        <p class="mt-2 font-semibold">View Orders</p>
                    </Link>

                    <Link
                        href="/vendor/finance"
                        class="rounded-xl border bg-card p-5 text-card-foreground transition hover:border-primary"
                    >
                        <p class="text-sm text-muted-foreground">
                            Finance & Payments
                        </p>
                        <p class="mt-2 font-semibold">View Statements</p>
                    </Link>
                </div>

                <section
                    class="space-y-4 rounded-xl border bg-card p-5 text-card-foreground"
                >
                    <div>
                        <h2 class="text-lg font-semibold">
                            Incoming RFQ Invitations
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            Review requirements assigned to your company.
                        </p>
                    </div>

                    <div
                        v-if="!requirements?.data.length"
                        class="rounded-lg border border-dashed px-4 py-12 text-center"
                    >
                        <h3 class="font-medium">No open RFQ invitations</h3>
                        <p class="mt-2 text-sm text-muted-foreground">
                            New sourcing opportunities will appear here.
                        </p>
                    </div>

                    <div
                        v-for="r in requirements?.data"
                        :key="r.id"
                        class="space-y-4 rounded-lg border p-4"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <div>
                                <h3 class="font-semibold">
                                    {{ r.part_number }}
                                </h3>
                                <p class="text-sm text-muted-foreground">
                                    {{ r.manufacturer }}
                                    | {{ r.quantity }} Pcs
                                </p>
                            </div>

                            <button
                                type="button"
                                class="rounded-lg bg-primary px-4 py-2 text-sm text-primary-foreground"
                                @click="openOffer(r.id)"
                            >
                                Submit Offer
                            </button>
                        </div>

                        <form
                            v-if="selected === r.id"
                            class="grid gap-4 border-t pt-4 sm:grid-cols-2"
                            @submit.prevent="submit(r.id)"
                        >
                            <label class="space-y-2 text-sm">
                                Available quantity
                                <input
                                    v-model.number="form.available_quantity"
                                    type="number"
                                    min="1"
                                    required
                                    class="block w-full rounded-lg border bg-background p-2"
                                />
                            </label>

                            <label class="space-y-2 text-sm">
                                Unit cost (USD)
                                <input
                                    v-model="form.cost"
                                    type="number"
                                    min="0.0001"
                                    step="0.0001"
                                    required
                                    class="block w-full rounded-lg border bg-background p-2"
                                />
                            </label>

                            <label class="space-y-2 text-sm">
                                Date code
                                <input
                                    v-model="form.date_code"
                                    required
                                    class="block w-full rounded-lg border bg-background p-2"
                                />
                            </label>

                            <label class="space-y-2 text-sm">
                                Lead time
                                <input
                                    v-model="form.lead_time"
                                    required
                                    class="block w-full rounded-lg border bg-background p-2"
                                />
                            </label>

                            <label class="space-y-2 text-sm">
                                Condition
                                <select
                                    v-model="form.part_condition"
                                    class="block w-full rounded-lg border bg-background p-2"
                                >
                                    <option
                                        v-for="condition in conditions"
                                        :key="condition"
                                    >
                                        {{ condition }}
                                    </option>
                                </select>
                            </label>

                            <label class="space-y-2 text-sm">
                                Packaging
                                <input
                                    v-model="form.packaging"
                                    class="block w-full rounded-lg border bg-background p-2"
                                />
                            </label>

                            <div class="sm:col-span-2">
                                <p
                                    v-for="(error, key) in form.errors"
                                    :key="key"
                                    class="text-sm text-destructive"
                                >
                                    {{ error }}
                                </p>
                            </div>

                            <div class="flex flex-wrap gap-3 sm:col-span-2">
                                <button
                                    type="submit"
                                    :disabled="form.processing"
                                    class="rounded-lg bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50"
                                >
                                    {{
                                        form.processing
                                            ? 'Submitting...'
                                            : 'Send Offer'
                                    }}
                                </button>

                                <button
                                    type="button"
                                    :disabled="form.processing"
                                    class="rounded-lg border px-4 py-2 text-sm"
                                    @click="selected = null"
                                >
                                    Cancel
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="flex gap-3 text-sm">
                        <Link
                            v-if="requirements?.prev_page_url"
                            :href="requirements.prev_page_url"
                            class="rounded-lg border px-3 py-2"
                        >
                            Previous
                        </Link>

                        <Link
                            v-if="requirements?.next_page_url"
                            :href="requirements.next_page_url"
                            class="rounded-lg border px-3 py-2"
                        >
                            Next
                        </Link>
                    </div>
                </section>

                <section
                    class="space-y-4 rounded-xl border bg-card p-5 text-card-foreground"
                >
                    <div>
                        <h2 class="text-lg font-semibold">My Quotations</h2>
                        <p class="text-sm text-muted-foreground">
                            Track your submitted offers.
                        </p>
                    </div>

                    <div
                        v-if="!offers.length"
                        class="rounded-lg border border-dashed px-4 py-12 text-center"
                    >
                        <h3 class="font-medium">No quotations submitted</h3>
                        <p class="mt-2 text-sm text-muted-foreground">
                            Your submitted offers will appear here.
                        </p>
                    </div>

                    <div v-else class="overflow-x-auto">
                        <table
                            class="w-full text-left text-sm whitespace-nowrap"
                        >
                            <thead class="bg-muted text-muted-foreground">
                                <tr>
                                    <th class="p-3">Part Number</th>
                                    <th class="p-3">Quantity</th>
                                    <th class="p-3">Unit Cost (USD)</th>
                                    <th class="p-3">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="o in offers"
                                    :key="o.id"
                                    class="border-b"
                                >
                                    <td class="p-3 font-medium">
                                        {{ o.part_number }}
                                    </td>
                                    <td class="p-3">
                                        {{ o.available_quantity }}
                                    </td>
                                    <td class="p-3">USD {{ o.cost }}</td>
                                    <td class="p-3">
                                        <span
                                            class="rounded-full border px-3 py-1 text-xs capitalize"
                                        >
                                            {{ o.status }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>
        </div>
    </AppLayout>
</template>
