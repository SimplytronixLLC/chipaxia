<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import type { BreadcrumbItem } from '@/types';

type Order = {
    id: number;
    erp_order_reference: string;
    part_number: string;
    quantity: number;
    cost: string;
    status: string;
    inspection_status: string;
    carrier: string | null;
    tracking_number: string | null;
    company?: string;
};

const props = defineProps<{
    admin: boolean;
    orders: Order[];
    eligible: {
        id: number;
        part_number: string;
        quantity: number;
    }[];
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    {
        title: 'Vendor Network',
        href: props.admin ? '/admin/vendor-network' : '/vendor',
    },
    {
        title: 'Purchase Orders',
        href: props.admin ? '/admin/vendor-orders' : '/vendor/orders',
    },
]);

const issue = useForm({
    vendor_response_id: '',
    erp_order_reference: '',
    confirmed: false,
});

const action = useForm({
    action: '',
    carrier: '',
    tracking_number: '',
});

const summary = computed(() => [
    {
        label: 'Orders displayed',
        count: props.orders.length,
    },
    {
        label: 'Awaiting acknowledgement',
        count: props.orders.filter((o) => o.status === 'issued').length,
    },
    {
        label: 'Acknowledged',
        count: props.orders.filter((o) => o.status === 'acknowledged').length,
    },
    {
        label: 'Shipped',
        count: props.orders.filter((o) => o.status === 'shipped').length,
    },
]);

function update(id: number, name: string) {
    action.action = name;

    action.post('/vendor/orders/' + id + '/update', {
        preserveScroll: true,
        onSuccess: () => action.reset(),
    });
}

function statusClass(status: string) {
    switch (status) {
        case 'issued':
        case 'pending':
            return 'bg-amber-500/10 text-amber-600 dark:text-amber-400';
        case 'acknowledged':
        case 'shipped':
            return 'bg-blue-500/10 text-blue-600 dark:text-blue-400';
        case 'received':
        case 'passed':
            return 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400';
        case 'failed':
            return 'bg-red-500/10 text-red-600 dark:text-red-400';
        default:
            return 'bg-muted text-muted-foreground';
    }
}
</script>

<template>
    <Head title="Purchase Orders" />

    <component
        :is="admin ? AdminLayout : AppLayout"
        v-bind="admin ? {} : { breadcrumbs }"
    >
        <template v-if="admin" #title>Purchase Orders</template>
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Purchase Orders
                    </h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Manage orders, shipment updates and inspection status.
                    </p>
                </div>

                <Link
                    :href="admin ? '/admin/vendor-network' : '/vendor'"
                    class="rounded-lg border px-4 py-2 text-sm"
                >
                    Back to Vendor Network
                </Link>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div
                    v-for="item in summary"
                    :key="item.label"
                    class="rounded-xl border bg-card p-5 text-card-foreground"
                >
                    <p class="text-sm text-muted-foreground">
                        {{ item.label }}
                    </p>
                    <p class="mt-2 text-3xl font-semibold">
                        {{ item.count }}
                    </p>
                </div>
            </div>

            <form
                v-if="admin"
                class="space-y-4 rounded-xl border bg-card p-5 text-card-foreground"
                @submit.prevent="
                    issue.post('/admin/vendor-orders', {
                        preserveScroll: true,
                        onSuccess: () => issue.reset(),
                    })
                "
            >
                <div>
                    <h2 class="text-lg font-semibold">Record Purchase Order</h2>
                    <p class="text-sm text-muted-foreground">
                        Create and approve the actual PO in Dolibarr first. This
                        form does not create an ERP order.
                    </p>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <label class="space-y-2 text-sm">
                        Accepted vendor offer
                        <select
                            v-model="issue.vendor_response_id"
                            required
                            class="block w-full rounded-lg border bg-background p-2"
                        >
                            <option value="">Select accepted offer</option>
                            <option
                                v-for="o in eligible"
                                :key="o.id"
                                :value="String(o.id)"
                            >
                                {{ o.part_number }} | {{ o.quantity }} Pcs
                            </option>
                        </select>
                    </label>

                    <label class="space-y-2 text-sm">
                        ERP purchase order reference
                        <input
                            v-model="issue.erp_order_reference"
                            required
                            class="block w-full rounded-lg border bg-background p-2"
                        />
                    </label>
                </div>

                <label class="flex items-start gap-2 text-sm">
                    <input
                        v-model="issue.confirmed"
                        type="checkbox"
                        required
                        class="mt-1"
                    />
                    I verified the approved PO, supplier, quantity and price in
                    ERP.
                </label>

                <p
                    v-for="(error, key) in issue.errors"
                    :key="key"
                    class="text-sm text-destructive"
                >
                    {{ error }}
                </p>

                <button
                    type="submit"
                    :disabled="issue.processing || !issue.confirmed"
                    class="rounded-lg bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50"
                >
                    Record Purchase Order
                </button>
            </form>

            <section
                class="space-y-4 rounded-xl border bg-card p-5 text-card-foreground"
            >
                <div>
                    <h2 class="text-lg font-semibold">
                        Purchase Order Register
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        View purchase orders and their current status.
                    </p>
                </div>

                <div
                    v-if="!orders.length"
                    class="rounded-lg border border-dashed px-4 py-12 text-center"
                >
                    <h3 class="font-medium">No purchase orders available</h3>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Purchase orders will appear here once recorded.
                    </p>
                </div>

                <article
                    v-for="o in orders"
                    :key="o.id"
                    class="space-y-4 rounded-xl border p-4"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div>
                            <p class="text-xs text-muted-foreground">
                                {{ o.erp_order_reference }}
                            </p>
                            <h3 class="text-lg font-semibold">
                                {{ o.part_number }}
                            </h3>
                            <p
                                v-if="admin && o.company"
                                class="text-sm text-muted-foreground"
                            >
                                {{ o.company }}
                            </p>
                        </div>

                        <span
                            :class="statusClass(o.status)"
                            class="rounded-full px-3 py-1 text-xs font-medium capitalize"
                        >
                            {{ o.status }}
                        </span>
                    </div>

                    <div
                        class="grid gap-4 rounded-lg bg-muted/40 p-4 sm:grid-cols-2 lg:grid-cols-3"
                    >
                        <div>
                            <p class="text-xs text-muted-foreground">
                                Quantity
                            </p>
                            <p class="mt-1 font-medium">{{ o.quantity }} Pcs</p>
                        </div>

                        <div>
                            <p class="text-xs text-muted-foreground">
                                Unit Price
                            </p>
                            <p class="mt-1 font-medium">USD {{ o.cost }}</p>
                        </div>

                        <div>
                            <p class="text-xs text-muted-foreground">
                                Inspection
                            </p>
                            <span
                                :class="statusClass(o.inspection_status)"
                                class="mt-1 inline-block rounded-full px-2 py-1 text-xs capitalize"
                            >
                                {{ o.inspection_status }}
                            </span>
                        </div>
                    </div>

                    <div
                        v-if="o.tracking_number"
                        class="rounded-lg border p-3 text-sm"
                    >
                        <p class="font-medium">Shipment Details</p>
                        <p class="mt-2 text-muted-foreground">
                            Carrier: {{ o.carrier }}
                        </p>
                        <p class="break-all">
                            Tracking: {{ o.tracking_number }}
                        </p>
                    </div>

                    <button
                        v-if="!admin && o.status === 'issued'"
                        :disabled="action.processing"
                        class="rounded-lg bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50"
                        @click="update(o.id, 'acknowledge')"
                    >
                        Acknowledge Purchase Order
                    </button>

                    <form
                        v-if="!admin && o.status === 'acknowledged'"
                        class="space-y-3 border-t pt-4"
                        @submit.prevent="update(o.id, 'ship')"
                    >
                        <h4 class="text-sm font-semibold">Update Shipment</h4>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <input
                                v-model="action.carrier"
                                required
                                placeholder="Carrier"
                                aria-label="Carrier"
                                class="w-full rounded-lg border bg-background p-2 text-sm"
                            />
                            <input
                                v-model="action.tracking_number"
                                required
                                placeholder="Tracking number"
                                aria-label="Tracking number"
                                class="w-full rounded-lg border bg-background p-2 text-sm"
                            />
                        </div>

                        <button
                            type="submit"
                            :disabled="action.processing"
                            class="rounded-lg bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50"
                        >
                            Confirm Shipment
                        </button>
                    </form>

                    <button
                        v-if="admin && o.status === 'shipped'"
                        :disabled="action.processing"
                        class="rounded-lg bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50"
                        @click="update(o.id, 'receive')"
                    >
                        Confirm Receipt
                    </button>

                    <div
                        v-if="
                            admin &&
                            o.status === 'received' &&
                            o.inspection_status === 'pending'
                        "
                        class="flex flex-wrap gap-3"
                    >
                        <button
                            :disabled="action.processing"
                            class="rounded-lg bg-emerald-700 px-4 py-2 text-sm text-white disabled:opacity-50"
                            @click="update(o.id, 'pass')"
                        >
                            Pass Inspection
                        </button>

                        <button
                            :disabled="action.processing"
                            class="rounded-lg bg-destructive px-4 py-2 text-sm text-white disabled:opacity-50"
                            @click="update(o.id, 'fail')"
                        >
                            Fail Inspection
                        </button>
                    </div>
                </article>

                <p
                    v-for="(error, key) in action.errors"
                    :key="key"
                    class="text-sm text-destructive"
                >
                    {{ error }}
                </p>
            </section>
        </div>
    </component>
</template>
