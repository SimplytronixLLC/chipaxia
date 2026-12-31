<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import type { BreadcrumbItem } from '@/types';

type FinanceRecord = {
    id: number;
    invoice_reference: string;
    erp_order_reference: string;
    amount_cents: number;
    paid_cents: number;
    due_date: string | null;
    verified_at: string;
};

const props = defineProps<{
    admin: boolean;
    orders: {
        id: number;
        erp_order_reference: string;
    }[];
    records: {
        data: FinanceRecord[];
        next_page_url: string | null;
        prev_page_url: string | null;
    };
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    {
        title: 'Vendor Network',
        href: props.admin ? '/admin/vendor-network' : '/vendor',
    },
    {
        title: 'Finance & Payments',
        href: props.admin ? '/admin/vendor-finance' : '/vendor/finance',
    },
]);

const form = useForm({
    vendor_order_id: '',
    invoice_reference: '',
    amount_cents: 0,
    paid_cents: 0,
    due_date: '',
    confirmed: false,
});

const money = (cents: number) =>
    new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
    }).format(cents / 100);

const totalInvoiced = computed(() =>
    props.records.data.reduce((sum, r) => sum + Number(r.amount_cents), 0),
);

const totalPaid = computed(() =>
    props.records.data.reduce((sum, r) => sum + Number(r.paid_cents), 0),
);

const outstanding = computed(() => totalInvoiced.value - totalPaid.value);

function paymentStatus(record: FinanceRecord) {
    const amount = Number(record.amount_cents);
    const paid = Number(record.paid_cents);

    if (paid === amount) return 'Paid';
    if (paid > 0) return 'Partially paid';
    return 'Unpaid';
}

function paymentClass(record: FinanceRecord) {
    const status = paymentStatus(record);

    if (status === 'Paid') {
        return 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400';
    }

    if (status === 'Partially paid') {
        return 'bg-amber-500/10 text-amber-600 dark:text-amber-400';
    }

    return 'bg-red-500/10 text-red-600 dark:text-red-400';
}
</script>

<template>
    <Head title="Finance & Payments" />

    <component
        :is="admin ? AdminLayout : AppLayout"
        v-bind="admin ? {} : { breadcrumbs }"
    >
        <template v-if="admin" #title>Finance & Payments</template>
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Finance & Payments
                    </h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Track verified invoices, payments and outstanding
                        balances.
                    </p>
                </div>

                <Link
                    :href="admin ? '/admin/vendor-network' : '/vendor'"
                    class="rounded-lg border px-4 py-2 text-sm"
                >
                    Back to Vendor Network
                </Link>
            </div>

            <div class="rounded-xl border bg-muted/40 p-4 text-sm">
                <p class="font-medium">Currency: USD</p>
                <p class="mt-1 text-muted-foreground">
                    Financial records reflect the last manually verified ERP
                    balances. This workspace does not initiate payments.
                </p>
            </div>

            <div>
                <h2 class="mb-3 text-sm font-medium text-muted-foreground">
                    Financial summary for records on this page
                </h2>

                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div
                        class="rounded-xl border bg-card p-5 text-card-foreground"
                    >
                        <p class="text-sm text-muted-foreground">
                            Invoices displayed
                        </p>
                        <p class="mt-2 text-2xl font-semibold">
                            {{ records.data.length }}
                        </p>
                    </div>

                    <div
                        class="rounded-xl border bg-card p-5 text-card-foreground"
                    >
                        <p class="text-sm text-muted-foreground">
                            Total Invoiced
                        </p>
                        <p class="mt-2 text-2xl font-semibold break-words">
                            {{ money(totalInvoiced) }}
                        </p>
                    </div>

                    <div
                        class="rounded-xl border bg-card p-5 text-card-foreground"
                    >
                        <p class="text-sm text-muted-foreground">Total Paid</p>
                        <p
                            class="mt-2 text-2xl font-semibold break-words text-emerald-600 dark:text-emerald-400"
                        >
                            {{ money(totalPaid) }}
                        </p>
                    </div>

                    <div
                        class="rounded-xl border bg-card p-5 text-card-foreground"
                    >
                        <p class="text-sm text-muted-foreground">
                            Outstanding Balance
                        </p>
                        <p
                            class="mt-2 text-2xl font-semibold break-words text-amber-600 dark:text-amber-400"
                        >
                            {{ money(outstanding) }}
                        </p>
                    </div>
                </div>
            </div>

            <form
                v-if="admin"
                class="space-y-4 rounded-xl border bg-card p-5 text-card-foreground"
                @submit.prevent="
                    form.post('/admin/vendor-finance', {
                        preserveScroll: true,
                        onSuccess: () => form.reset(),
                    })
                "
            >
                <div>
                    <h2 class="text-lg font-semibold">
                        Record Verified ERP Invoice
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Record an invoice or update its cumulative payment
                        balance.
                    </p>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <label class="space-y-2 text-sm">
                        Purchase Order
                        <select
                            v-model="form.vendor_order_id"
                            required
                            class="block w-full rounded-lg border bg-background p-2"
                        >
                            <option value="">Select purchase order</option>
                            <option
                                v-for="o in orders"
                                :key="o.id"
                                :value="String(o.id)"
                            >
                                {{ o.erp_order_reference }}
                            </option>
                        </select>
                    </label>

                    <label class="space-y-2 text-sm">
                        ERP Invoice Reference
                        <input
                            v-model="form.invoice_reference"
                            required
                            class="block w-full rounded-lg border bg-background p-2"
                        />
                    </label>

                    <label class="space-y-2 text-sm">
                        Invoice Amount (US cents)
                        <input
                            v-model.number="form.amount_cents"
                            type="number"
                            min="1"
                            step="1"
                            required
                            class="block w-full rounded-lg border bg-background p-2"
                        />
                        <span class="block text-xs text-muted-foreground">
                            100 cents = USD 1.00
                        </span>
                    </label>

                    <label class="space-y-2 text-sm">
                        Total Paid (US cents)
                        <input
                            v-model.number="form.paid_cents"
                            type="number"
                            min="0"
                            step="1"
                            :max="form.amount_cents"
                            required
                            class="block w-full rounded-lg border bg-background p-2"
                        />
                    </label>

                    <label class="space-y-2 text-sm">
                        Payment Due Date
                        <input
                            v-model="form.due_date"
                            type="date"
                            class="block w-full rounded-lg border bg-background p-2"
                        />
                    </label>
                </div>

                <div
                    class="grid gap-4 rounded-lg bg-muted/40 p-4 sm:grid-cols-3"
                >
                    <div>
                        <p class="text-xs text-muted-foreground">
                            Invoice Amount
                        </p>
                        <p class="mt-1 font-semibold">
                            {{ money(form.amount_cents) }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-muted-foreground">Total Paid</p>
                        <p class="mt-1 font-semibold">
                            {{ money(form.paid_cents) }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-muted-foreground">Outstanding</p>
                        <p class="mt-1 font-semibold">
                            {{ money(form.amount_cents - form.paid_cents) }}
                        </p>
                    </div>
                </div>

                <label class="flex items-start gap-2 text-sm">
                    <input
                        v-model="form.confirmed"
                        type="checkbox"
                        required
                        class="mt-1"
                    />
                    I verified this invoice and cumulative payments in Dolibarr.
                </label>

                <p
                    v-for="(error, key) in form.errors"
                    :key="key"
                    class="text-sm text-destructive"
                >
                    {{ error }}
                </p>

                <button
                    type="submit"
                    :disabled="form.processing || !form.confirmed"
                    class="rounded-lg bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50"
                >
                    {{
                        form.processing ? 'Saving...' : 'Save Verified Balance'
                    }}
                </button>
            </form>

            <section
                class="space-y-4 rounded-xl border bg-card p-5 text-card-foreground"
            >
                <div>
                    <h2 class="text-lg font-semibold">Invoice Register</h2>
                    <p class="text-sm text-muted-foreground">
                        View verified invoice and payment records.
                    </p>
                </div>

                <div
                    v-if="!records.data.length"
                    class="rounded-lg border border-dashed px-4 py-12 text-center"
                >
                    <h3 class="font-medium">No invoice records available</h3>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Verified invoices and payments will appear here.
                    </p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-muted text-muted-foreground">
                            <tr>
                                <th class="p-3">Invoice</th>
                                <th class="p-3">Purchase Order</th>
                                <th class="p-3 text-right">Invoice Amount</th>
                                <th class="p-3 text-right">Paid</th>
                                <th class="p-3 text-right">Outstanding</th>
                                <th class="p-3">Status</th>
                                <th class="p-3">Due Date</th>
                                <th class="p-3">Last Verified</th>
                            </tr>
                        </thead>

                        <tbody>
                            <tr
                                v-for="r in records.data"
                                :key="r.id"
                                class="border-b"
                            >
                                <td class="p-3 font-medium">
                                    {{ r.invoice_reference }}
                                </td>
                                <td class="p-3">
                                    {{ r.erp_order_reference }}
                                </td>
                                <td class="p-3 text-right tabular-nums">
                                    {{ money(r.amount_cents) }}
                                </td>
                                <td class="p-3 text-right tabular-nums">
                                    {{ money(r.paid_cents) }}
                                </td>
                                <td
                                    class="p-3 text-right font-medium tabular-nums"
                                >
                                    {{ money(r.amount_cents - r.paid_cents) }}
                                </td>
                                <td class="p-3">
                                    <span
                                        :class="paymentClass(r)"
                                        class="rounded-full px-3 py-1 text-xs font-medium"
                                    >
                                        {{ paymentStatus(r) }}
                                    </span>
                                </td>
                                <td class="p-3">
                                    {{ r.due_date || 'Not recorded' }}
                                </td>
                                <td class="p-3 text-muted-foreground">
                                    {{ r.verified_at }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="flex gap-3 text-sm">
                    <Link
                        v-if="records.prev_page_url"
                        :href="records.prev_page_url"
                        class="rounded-lg border px-3 py-2"
                    >
                        Previous
                    </Link>

                    <Link
                        v-if="records.next_page_url"
                        :href="records.next_page_url"
                        class="rounded-lg border px-3 py-2"
                    >
                        Next
                    </Link>
                </div>
            </section>
        </div>
    </component>
</template>
