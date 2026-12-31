<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
const props = defineProps<{
    links: { user_id: number; supplier_reference: string }[];
    mappings: { supplier_reference: string; erp_supplier_code: string }[];
    vendors: { id: number; company: string; name: string }[];
    rfqs: {
        id: number;
        reference: string;
        part_number: string;
        quantity: number;
    }[];
    offers: {
        id: number;
        user_id: number;
        company: string;
        part_number: string;
        reference: string;
        available_quantity: number;
        cost: string;
        lead_time: string;
        status: string;
    }[];
}>();
const form = useForm({ rfq_id: '', vendor_ids: [] as number[] });
const mapping = useForm({ user_id: '', supplier_reference: '' });
const acceptance = useForm({ supplier_reference: '' });
function linked(id: number) {
    return props.links.find((l) => l.user_id === id)?.supplier_reference || '';
}
function accept(id: number, userId: number) {
    const supplier = linked(userId);
    if (
        !supplier ||
        !window.confirm(
            'Accept this offer and queue supplier proposal synchronization?',
        )
    )
        return;
    acceptance.supplier_reference = supplier;
    acceptance.post('/admin/vendor-network/offers/' + id + '/accept', {
        preserveScroll: true,
    });
}
const recommendations = ref<
    {
        id: number;
        company: string;
        historical_offers: number;
        last_offer_at: string;
    }[]
>([]);
const recommendationError = ref('');
const recommendationLoading = ref(false);
async function recommend() {
    if (!form.rfq_id) return;
    const rfq = form.rfq_id;
    recommendationLoading.value = true;
    recommendationError.value = '';
    recommendations.value = [];
    try {
        const response = await fetch(
            '/admin/vendor-network/recommend?rfq_id=' + encodeURIComponent(rfq),
            {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            },
        );
        if (!response.ok) throw new Error('Unable to load recommendations.');
        const data = await response.json();
        if (form.rfq_id === rfq) recommendations.value = data.matches;
    } catch {
        recommendationError.value = 'Unable to load recommendations.';
    } finally {
        recommendationLoading.value = false;
    }
}
</script>
<template>
    <Head title="Vendor Network Administration" />
    <AdminLayout>
        <template #title>Vendor Network Management</template>

        <div class="space-y-6">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="rounded-xl border border-slate-200 bg-white p-5">
                    <p class="text-sm text-slate-500">
                        Approved vendors displayed
                    </p>
                    <p class="mt-2 text-3xl font-semibold">
                        {{ vendors.length }}
                    </p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-5">
                    <p class="text-sm text-slate-500">ERP links displayed</p>
                    <p class="mt-2 text-3xl font-semibold">
                        {{ links.length }}
                    </p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-5">
                    <p class="text-sm text-slate-500">
                        Available RFQs displayed
                    </p>
                    <p class="mt-2 text-3xl font-semibold">{{ rfqs.length }}</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-5">
                    <p class="text-sm text-slate-500">
                        Received offers displayed
                    </p>
                    <p class="mt-2 text-3xl font-semibold">
                        {{ offers.length }}
                    </p>
                </div>
            </div>
            <div>
                <h2 class="text-2xl font-semibold">Vendor Network</h2>
                <p class="mt-1 text-sm text-slate-500">
                    Manage supplier mappings, distribute RFQs and review vendor
                    quotations.
                </p>
            </div>
            <nav
                class="flex flex-wrap gap-4 rounded-xl border border-slate-200 bg-white p-4 text-sm font-medium text-blue-700"
            >
                <Link href="/admin/vendor-orders">Purchase orders</Link
                ><Link href="/admin/vendor-finance">Vendor finance</Link>
            </nav>
            <form
                class="space-y-4 rounded-xl border border-slate-200 bg-white p-5"
                @submit.prevent="
                    mapping.post('/admin/vendor-network/link', {
                        preserveScroll: true,
                        onSuccess: () => mapping.reset(),
                    })
                "
            >
                <h2 class="text-xl font-semibold">
                    Link vendor to ERP supplier
                </h2>
                <select
                    v-model="mapping.user_id"
                    required
                    class="w-full rounded-lg border border-slate-300 bg-white p-2.5 text-slate-950"
                >
                    <option value="">Select vendor</option>
                    <option
                        v-for="v in vendors"
                        :key="v.id"
                        :value="String(v.id)"
                        :disabled="!!linked(v.id)"
                    >
                        {{ v.company || v.name }} {{ linked(v.id) }}
                    </option>
                </select>
                <select
                    v-model="mapping.supplier_reference"
                    required
                    class="w-full rounded-lg border border-slate-300 bg-white p-2.5 text-slate-950"
                >
                    <option value="">Select active ERP mapping</option>
                    <option
                        v-for="m in mappings"
                        :key="m.supplier_reference"
                        :value="m.supplier_reference"
                    >
                        {{ m.supplier_reference }} · {{ m.erp_supplier_code }}
                    </option>
                </select>
                <p
                    v-for="(error, key) in mapping.errors"
                    :key="key"
                    class="text-red-600"
                >
                    {{ error }}
                </p>
                <button
                    :disabled="mapping.processing"
                    class="rounded bg-slate-900 px-4 py-2 text-white"
                >
                    Confirm supplier identity and link
                </button>
            </form>
            <form
                class="space-y-4 rounded-xl border border-slate-200 bg-white p-5"
                @submit.prevent="
                    form.post('/admin/vendor-network/invite', {
                        preserveScroll: true,
                        onSuccess: () => form.reset(),
                    })
                "
            >
                <h2 class="text-xl font-semibold">Distribute requirement</h2>
                <select
                    v-model="form.rfq_id"
                    @change="
                        recommendations = [];
                        form.vendor_ids = [];
                    "
                    required
                    class="w-full rounded-lg border border-slate-300 bg-white p-2.5 text-slate-950"
                >
                    <option value="">Select RFQ</option>
                    <option v-for="r in rfqs" :key="r.id" :value="String(r.id)">
                        {{ r.reference }} · {{ r.part_number }} ·
                        {{ r.quantity }} Pcs
                    </option>
                </select>
                <button
                    type="button"
                    :disabled="!form.rfq_id || recommendationLoading"
                    class="rounded border px-3 py-2"
                    @click="recommend"
                >
                    Find matching vendors
                </button>
                <p v-if="recommendationError" class="text-red-600">
                    {{ recommendationError }}
                </p>
                <div
                    v-if="recommendations.length"
                    class="space-y-2 rounded border p-3"
                >
                    <p>Historical matches, not confirmed stock.</p>
                    <label
                        v-for="v in recommendations"
                        :key="v.id"
                        class="block"
                        ><input
                            v-model="form.vendor_ids"
                            type="checkbox"
                            :value="v.id"
                        />
                        {{ v.company }} · {{ v.historical_offers }} previous
                        offers</label
                    >
                </div>
                <div class="max-h-64 overflow-auto">
                    <label v-for="v in vendors" :key="v.id" class="block p-2"
                        ><input
                            v-model="form.vendor_ids"
                            type="checkbox"
                            :value="v.id"
                        />
                        {{ v.company || v.name }}</label
                    >
                </div>
                <p
                    v-for="(error, key) in form.errors"
                    :key="key"
                    class="text-red-600"
                >
                    {{ error }}
                </p>
                <button
                    :disabled="form.processing || !form.vendor_ids.length"
                    class="rounded bg-slate-900 px-4 py-2 text-white"
                >
                    Assign to selected vendors
                </button>
            </form>
            <section
                class="space-y-4 rounded-xl border border-slate-200 bg-white p-5"
            >
                <h2 class="text-lg font-semibold">Received Vendor Offers</h2>
                <p class="text-sm text-slate-500">
                    Review quotations and accept offers from verified suppliers.
                </p>
                <div
                    v-if="!offers.length"
                    class="rounded-lg border border-dashed border-slate-300 p-10 text-center"
                >
                    <p class="font-medium">No vendor offers received</p>
                    <p class="mt-1 text-sm text-slate-500">
                        Submitted vendor quotations will appear here.
                    </p>
                </div>
                <div v-if="offers.length" class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-100 text-slate-600">
                            <tr>
                                <th class="p-3 whitespace-nowrap">RFQ</th>
                                <th class="p-3 whitespace-nowrap">Vendor</th>
                                <th class="p-3 whitespace-nowrap">Part</th>
                                <th class="p-3 whitespace-nowrap">Quantity</th>
                                <th class="p-3 whitespace-nowrap">USD/pc</th>
                                <th class="p-3 whitespace-nowrap">Lead time</th>
                                <th class="p-3 whitespace-nowrap">Status</th>
                                <th class="p-3 whitespace-nowrap">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="o in offers"
                                :key="o.id"
                                class="border-t"
                            >
                                <td class="p-3 whitespace-nowrap">
                                    {{ o.reference }}
                                </td>
                                <td class="p-3 whitespace-nowrap">
                                    {{ o.company }}
                                </td>
                                <td class="p-3 whitespace-nowrap">
                                    {{ o.part_number }}
                                </td>
                                <td class="p-3 whitespace-nowrap">
                                    {{ o.available_quantity }}
                                </td>
                                <td class="p-3 whitespace-nowrap">
                                    {{ o.cost }}
                                </td>
                                <td class="p-3 whitespace-nowrap">
                                    {{ o.lead_time }}
                                </td>
                                <td class="p-3 whitespace-nowrap">
                                    {{ o.status }}
                                </td>
                                <td class="p-3 whitespace-nowrap">
                                    <button
                                        v-if="
                                            o.status === 'submitted' &&
                                            linked(o.user_id)
                                        "
                                        :disabled="acceptance.processing"
                                        class="rounded border px-2 py-1"
                                        @click="accept(o.id, o.user_id)"
                                    >
                                        Accept</button
                                    ><span v-else-if="o.status === 'submitted'"
                                        >Link supplier first</span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p
                    v-for="(error, key) in acceptance.errors"
                    :key="key"
                    class="text-red-600"
                >
                    {{ error }}
                </p>
            </section>
        </div>
    </AdminLayout>
</template>
